<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\WorkType;
use App\Tests\Support\TestData;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Anomalie relevée par Zakaria au checkpoint 3 : le formulaire du catalogue envoie « type= » et « site= »
 * vides quand on garde « Tous les types » / « Les deux médiathèques » → HTTP 400.
 * Les filtres vides ou invalides doivent être ignorés, jamais faire planter la page.
 */
final class CatalogFiltersTest extends WebTestCase
{
    private KernelBrowser $client;
    private TestData $data;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->data = new TestData(self::getContainer()->get(EntityManagerInterface::class), new \DateTimeImmutable());
        $this->data->typedWorkWithCopies('Maus — l\'intégrale', WorkType::Comic, [$this->data->talborjt]);
        $this->data->workWithCopies('Germinal', [$this->data->hay]);
    }

    /** Exactement l'URL produite par le formulaire avec les valeurs par défaut. */
    public function testEmptyTypeAndSiteFromTheDefaultFormAreIgnored(): void
    {
        $this->client->request('GET', '/catalogue?q=Maus&type=&site=');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.list-group', 'Maus');
    }

    public function testSubmittingTheRealFormWithDefaultFiltersWorks(): void
    {
        $crawler = $this->client->request('GET', '/catalogue');
        $this->client->submit($crawler->selectButton('Chercher')->form(['q' => 'Maus']));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.list-group', 'Maus');
        self::assertSelectorTextNotContains('.list-group', 'Germinal');
    }

    public function testInvalidSiteTypeAndPageAreIgnored(): void
    {
        $this->client->request('GET', '/catalogue?site=abc&type=roman&page=xyz');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', '2 résultats');
    }

    public function testQueryAloneSearches(): void
    {
        $this->client->request('GET', '/catalogue?q=Germinal');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.list-group', 'Germinal');
        self::assertSelectorTextNotContains('.list-group', 'Maus');
    }

    public function testSearchingMausFindsTheComic(): void
    {
        $this->client->request('GET', '/catalogue?q=maus&type=comic&site='.$this->data->talborjt->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.list-group', 'Maus');
        self::assertSelectorTextContains('.list-group', 'Bande dessinée');
    }

    public function testOtherPagesIgnoreInvalidNumbersToo(): void
    {
        $librarian = User::create('biblio.filtres@test.test', 'Biblio', 'Test', [User::ROLE_LIBRARIAN, User::ROLE_ADMIN]);
        $librarian->setPassword('not-used');
        $librarian->setSite($this->data->talborjt);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($librarian);
        $em->flush();
        $this->client->loginUser($librarian);

        foreach (['/statistiques?jours=', '/statistiques?jours=abc', '/guichet?site=', '/guichet?site=abc'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
        }
    }
}
