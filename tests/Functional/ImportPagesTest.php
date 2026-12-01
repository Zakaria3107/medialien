<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\OpenLibrary\OpenLibraryClient;
use App\Repository\EditionRepository;
use App\Service\CatalogImportService;
use App\Tests\Support\TestData;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Écrans d'import ISBN et commande console, avec Open Library simulé (aucun appel réseau). */
final class ImportPagesTest extends WebTestCase
{
    private KernelBrowser $client;
    private User $librarian;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot(); // garder le faux client Open Library entre deux requêtes
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $data = new TestData($em, new \DateTimeImmutable());

        $this->librarian = User::create('biblio.import@test.test', 'Biblio', 'Import', [User::ROLE_LIBRARIAN]);
        $this->librarian->setPassword('not-used');
        $this->librarian->setSite($data->talborjt);
        $em->persist($this->librarian);
        $em->flush();

        $books = [
            'ISBN:9782070360024' => ['title' => 'L\'étranger', 'authors' => [['name' => 'Albert Camus']], 'publishers' => [['name' => 'Gallimard']], 'publish_date' => '1971', 'number_of_pages' => 186],
            'ISBN:9782070360420' => ['title' => 'La peste', 'authors' => [['name' => 'Albert Camus']]],
        ];
        $fake = new MockHttpClient(static function (string $method, string $url) use ($books): MockResponse {
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

            return new MockResponse(json_encode(array_intersect_key($books, array_flip(explode(',', (string) $query['bibkeys']))) ?: new \stdClass(), \JSON_THROW_ON_ERROR));
        }, 'https://openlibrary.org');
        self::getContainer()->set(OpenLibraryClient::class, new OpenLibraryClient($fake, new ArrayAdapter()));
    }

    public function testSingleIsbnPreviewThenCreate(): void
    {
        $this->client->loginUser($this->librarian);
        $crawler = $this->client->request('GET', '/guichet/import');
        $this->client->submit($crawler->selectButton('Voir l\'aperçu')->form(['isbn' => '978-2-07-036002-4']));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'À créer');
        self::assertSelectorTextContains('body', 'Gallimard');

        $this->client->submit($this->client->getCrawler()->selectButton('Créer la fiche')->form());
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-success', 'Fiche créée : « L\'étranger » (ISBN 9782070360024)');
        self::assertNotNull(self::getContainer()->get(EditionRepository::class)->findOneBy(['isbn' => '9782070360024']));
    }

    public function testBatchShowsOneResultPerLine(): void
    {
        $this->client->loginUser($this->librarian);
        $crawler = $this->client->request('GET', '/guichet/import');
        $this->client->submit($crawler->selectButton('Importer le lot')->form([
            'isbns' => "9782070360024\n2-07-036042-3\n9781234567897\nabc-123",
        ]));

        self::assertResponseIsSuccessful();
        $statuses = $this->client->getCrawler()->filter('#results tbody tr td:nth-child(3)')->each(static fn ($td): string => trim($td->text()));
        self::assertSame(['Créé', 'Créé, à compléter', 'Introuvable sur Open Library', 'ISBN invalide'], $statuses);
        self::assertSelectorTextContains('#summary', 'Créé : 1');

        $this->client->request('GET', '/guichet/import/a-completer');
        self::assertSelectorTextContains('.list-group', 'La peste');
    }

    public function testImportPagesAreReservedToLibrarians(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $member = User::create('lecteur.import@test.test', 'Lecteur', 'Test', [User::ROLE_MEMBER]);
        $member->setPassword('not-used');
        $em->persist($member);
        $em->flush();
        $this->client->loginUser($member);

        $this->client->request('GET', '/guichet/import');
        self::assertResponseStatusCodeSame(403);
    }

    public function testBatchWithoutCsrfTokenIsRejected(): void
    {
        $this->client->loginUser($this->librarian);
        $this->client->request('POST', '/guichet/import/lot', ['isbns' => '9782070360024']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testConsoleCommandImportsACsvFile(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'isbn');
        // ISBN-13 de La Peste : 978-2-07-036042-0 (la clé change entre ISBN-10 et ISBN-13).
        file_put_contents($file, "isbn;titre\n9782070360024;L'Étranger\n978-2-07-036042-0;La Peste\n");

        $tester = new CommandTester((new Application(self::$kernel))->find('app:catalog:import-isbn'));
        $tester->execute(['file' => $file]);
        unlink($file);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Créé : 1', $tester->getDisplay());
        self::assertStringContainsString('Créé, à compléter : 1', $tester->getDisplay());
    }

    public function testParseListAcceptsLinesAndCsvAndSkipsHeaders(): void
    {
        self::assertSame(
            ['9782070360024', '2-07-036042-3', '978 2 07 036002 4'],
            CatalogImportService::parseList("isbn,titre\n9782070360024,L'Étranger\r\n\n2-07-036042-3 ; La Peste\n\"978 2 07 036002 4\"\n"),
        );
    }
}
