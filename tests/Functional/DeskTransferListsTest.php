<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Tests\Support\TestData;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Écart relevé par Zakaria (checkpoint 5) : après le retour de Maus à Talborjt (consigne « À envoyer
 * à Hay »), Maus n'apparaissait pas dans « À envoyer (navette) » de Talborjt.
 * Ce test rejoue le parcours exact par les formulaires du guichet.
 */
final class DeskTransferListsTest extends WebTestCase
{
    private KernelBrowser $client;
    private TestData $data;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->data = new TestData($this->em, new \DateTimeImmutable());
    }

    public function testCopyReturnedForAReservationAtTheOtherSiteIsListedToSendThenToReceive(): void
    {
        [$work, [$maus]] = $this->data->workWithCopies('Maus — l\'intégrale', [$this->data->talborjt]);
        $this->data->openLoan($maus, $this->data->member('Emprunteur'), new \DateTimeImmutable('-7 days'));
        $kenza = $this->data->member('Kenza', homeSite: $this->data->hay);
        $this->data->waitingReservation($work, $kenza, $this->data->hay, new \DateTimeImmutable('-10 days'));
        $talborjtDesk = $this->librarian('talborjt', $this->data->talborjt);
        $hayDesk = $this->librarian('hay', $this->data->hay);

        $this->client->loginUser($talborjtDesk);
        $crawler = $this->client->request('GET', '/guichet');
        $this->client->submit($crawler->selectButton('Enregistrer le retour')->form(['barcode' => $maus->getBarcode()]));
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-primary', 'À envoyer à Hay Mohammadi : réservé par Kenza Test');
        self::assertSelectorTextContains('#outgoing', $maus->getBarcode());
        self::assertSelectorTextContains('#outgoing', 'Hay Mohammadi');

        $this->client->loginUser($hayDesk);
        $this->client->request('GET', '/guichet');
        self::assertSelectorTextContains('#incoming', $maus->getBarcode());
    }

    private function librarian(string $name, \App\Entity\Site $site): User
    {
        $user = User::create("biblio.{$name}@test.test", 'Biblio', ucfirst($name), [User::ROLE_LIBRARIAN]);
        $user->setPassword('not-used');
        $user->setSite($site);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
