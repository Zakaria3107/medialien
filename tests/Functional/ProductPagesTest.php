<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use App\Tests\Support\TestData;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Parcours N3 de bout en bout, par HTTP : catalogue, réservation, espace adhérent, guichet, statistiques. */
final class ProductPagesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private TestData $data;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->data = new TestData($this->em, new \DateTimeImmutable());
    }

    public function testCatalogSearchFindsByTitleAndByAuthor(): void
    {
        [$work] = $this->data->workWithCopies('Le Rocher de Tanios', [$this->data->talborjt]);
        $work->addContributor(\App\Entity\Contributor::create('Amin Maalouf'), \App\Enum\WorkRole::Author);
        $this->em->persist($work->getContributors()->first()->getContributor());
        $this->em->flush();

        $this->client->request('GET', '/catalogue?q=Tanios');
        self::assertSelectorTextContains('.list-group', 'Le Rocher de Tanios');

        $this->client->request('GET', '/catalogue?q=Maalouf');
        self::assertSelectorTextContains('.list-group', 'Le Rocher de Tanios');

        $this->client->request('GET', '/catalogue?q=introuvable-xyz');
        self::assertSelectorTextContains('.list-group', 'Aucun document');
    }

    public function testMemberReservesFromTheWorkPageAndSeesItInTheirSpace(): void
    {
        [$work, [$copy]] = $this->data->workWithCopies('Samarcande', [$this->data->hay]);
        $member = $this->data->member('Kenza', homeSite: $this->data->talborjt);
        $this->client->loginUser($member->getUser());

        $crawler = $this->client->request('GET', '/catalogue/oeuvre/'.$work->getId());
        $this->client->submit($crawler->selectButton('Réserver')->form(['pickup_site' => $this->data->talborjt->getId()]));
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-success', 'un exemplaire part vers Talborjt');
        $reservation = self::getContainer()->get(ReservationRepository::class)->findOneBy(['member' => $member]);
        self::assertSame(ReservationStatus::Waiting, $reservation?->getStatus());
        self::assertSame($copy->getId(), $reservation->getAssignedCopy()?->getId());

        $this->client->request('GET', '/mon-espace');
        self::assertSelectorTextContains('body', 'En route');
    }

    public function testReserveWithoutCsrfTokenIsRejected(): void
    {
        [$work] = $this->data->workWithCopies('Samarcande', [$this->data->hay]);
        $this->client->loginUser($this->data->member('Kenza')->getUser());

        $this->client->request('POST', '/catalogue/oeuvre/'.$work->getId().'/reserver', ['pickup_site' => $this->data->talborjt->getId()]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testLibrarianLendsAndTakesBackAtTheDesk(): void
    {
        [, [$copy]] = $this->data->workWithCopies('Texaco', [$this->data->talborjt]);
        $member = $this->data->member('Omar');
        $this->client->loginUser($this->librarian());

        $crawler = $this->client->request('GET', '/guichet');
        $this->client->submit($crawler->selectButton('Enregistrer le prêt')->form(['card' => $member->getCardNumber(), 'barcode' => $copy->getBarcode()]));
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Prêt enregistré');

        $this->client->submit($crawler->selectButton('Enregistrer le retour')->form(['barcode' => $copy->getBarcode()]));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-primary', 'À remettre en rayon');

        $this->em->clear();
        self::assertSame(0, self::getContainer()->get(LoanRepository::class)->count(['returnedAt' => null]));
        self::assertSame(CopyStatus::Available, $this->em->find(\App\Entity\Copy::class, $copy->getId())?->getStatus());
    }

    public function testDeskShowsTheRefusalReason(): void
    {
        [, [$copy]] = $this->data->workWithCopies('Texaco', [$this->data->talborjt]);
        $member = $this->data->member('Yassine');
        $this->data->unpaidFine($member, 6000);
        $this->client->loginUser($this->librarian());

        $crawler = $this->client->request('GET', '/guichet');
        $this->client->submit($crawler->selectButton('Enregistrer le prêt')->form(['card' => $member->getCardNumber(), 'barcode' => $copy->getBarcode()]));
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-danger', 'Prêt refusé : Pénalités impayées : 60,00 MAD');
    }

    public function testPagesAreReservedToTheRightRoles(): void
    {
        $librarian = $this->librarian(); // créé avant toute requête (le client redémarre le kernel entre deux requêtes)
        $this->client->loginUser($this->data->member('Salma')->getUser());
        foreach (['/guichet', '/statistiques', '/admin'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url.' doit être interdit à un adhérent');
        }

        $this->client->loginUser($librarian);
        foreach (['/guichet', '/statistiques', '/catalogue'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url.' doit être accessible au bibliothécaire');
        }
        self::assertSelectorExists('#rotation, .list-group');
    }

    /** Anomalie relevée par Zakaria : une mise de côté dépassée restait affichée tant qu'on ne cliquait pas. */
    public function testOpeningTheDeskExpiresOverdueHoldsAndServesTheNextInQueue(): void
    {
        $librarian = $this->librarian();
        [$work, [$copy]] = $this->data->workWithCopies('Sapiens', [$this->data->talborjt]);
        $first = $this->data->member('Premier');
        $second = $this->data->member('Second');
        $ready = $this->data->waitingReservation($work, $first, $this->data->talborjt, new \DateTimeImmutable('-12 days'));
        $waiting = $this->data->waitingReservation($work, $second, $this->data->talborjt, new \DateTimeImmutable('-11 days'));
        $ready->markReady($copy, new \DateTimeImmutable('-7 days')); // à retirer avant il y a 2 jours
        $copy->setStatus(CopyStatus::OnHold);
        $this->em->flush();

        $this->client->loginUser($librarian);
        $this->client->request('GET', '/guichet');

        self::assertResponseIsSuccessful();
        // Signalée dans l'encart durable « Délais dépassés aujourd'hui » (plus un message à usage unique).
        self::assertSelectorTextContains('#expired-today', '« Sapiens » — Premier Test');
        $this->em->clear();
        $repo = self::getContainer()->get(ReservationRepository::class);
        self::assertSame(ReservationStatus::Expired, $repo->find($ready->getId())?->getStatus());
        self::assertSame(ReservationStatus::Ready, $repo->find($waiting->getId())?->getStatus());
    }

    private function librarian(): User
    {
        $librarian = User::create('biblio.'.uniqid().'@test.test', 'Biblio', 'Test', [User::ROLE_LIBRARIAN]);
        $librarian->setPassword('not-used');
        $librarian->setSite($this->data->talborjt);
        $this->em->persist($librarian);
        $this->em->flush();

        return $librarian;
    }
}
