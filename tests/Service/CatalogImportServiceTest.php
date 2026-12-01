<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Contributor;
use App\Entity\Edition;
use App\Enum\EditionSource;
use App\Enum\ImportStatus;
use App\Enum\WorkRole;
use App\Exception\BusinessRuleException;
use App\OpenLibrary\OpenLibraryClient;
use App\OpenLibrary\OpenLibraryUnavailableException;
use App\Repository\EditionRepository;
use App\Service\CatalogImportService;
use App\Tests\Support\ServiceTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Import ISBN → fiches (DECISIONS Q5), avec Open Library simulé :
 * création, réutilisation d'une œuvre existante, fiche incomplète, introuvable, existant identique
 * ou en conflit (jamais écrasé), choix champ par champ, lot complet, panne réseau.
 */
final class CatalogImportServiceTest extends ServiceTestCase
{
    private const CAMUS = [
        'title' => 'L’étranger', // apostrophe typographique, minuscule : doit quand même reconnaître l'œuvre
        'authors' => [['name' => 'Albert Camus']],
        'publishers' => [['name' => 'Gallimard']],
        'publish_date' => '1971',
        'number_of_pages' => 186,
        'cover' => ['medium' => 'https://covers.openlibrary.org/b/id/1-M.jpg'],
    ];

    /** @var array<string, array<string, mixed>> ISBN => réponse simulée */
    private array $openLibrary = [];
    private int $httpCalls = 0;
    private bool $openLibraryDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        $fake = new MockHttpClient(function (string $method, string $url): MockResponse {
            ++$this->httpCalls;
            if ($this->openLibraryDown) {
                return new MockResponse('', ['error' => 'timeout']);
            }
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
            $payload = [];
            foreach (explode(',', (string) $query['bibkeys']) as $key) {
                if (isset($this->openLibrary[substr($key, 5)])) {
                    $payload[$key] = $this->openLibrary[substr($key, 5)];
                }
            }

            return new MockResponse(json_encode($payload, \JSON_THROW_ON_ERROR));
        }, 'https://openlibrary.org');
        self::getContainer()->set(OpenLibraryClient::class, new OpenLibraryClient($fake, new ArrayAdapter()));
    }

    public function testNewIsbnCreatesWorkEditionAndContributorsWithTraceability(): void
    {
        $this->openLibrary['9782070360024'] = self::CAMUS;

        $result = $this->import()->import('978-2-07-036002-4');

        self::assertSame(ImportStatus::Created, $result->status);
        $edition = $result->edition;
        self::assertNotNull($edition);
        self::assertSame('9782070360024', $edition->getIsbn());
        self::assertSame('Gallimard', $edition->getPublisher());
        self::assertSame(1971, $edition->getYear());
        self::assertSame(186, $edition->getPageCount());
        self::assertSame(EditionSource::OpenLibrary, $edition->getSource());
        self::assertEquals($this->now(), $edition->getImportedAt());
        self::assertFalse($edition->isIncomplete());
        self::assertSame('Albert Camus', $edition->getWork()->getCreatorsLabel());
    }

    public function testSameTitleAndAuthorReusesTheExistingWork(): void
    {
        [$work] = $this->data->workWithCopies('L\'Étranger', [$this->data->talborjt]);
        $camus = Contributor::create('Albert Camus');
        $this->em->persist($camus);
        $work->addContributor($camus, WorkRole::Author);
        $this->em->flush();
        $this->openLibrary['9782070360024'] = self::CAMUS;

        $preview = $this->import()->preview('9782070360024');
        self::assertSame($work, $preview->matchedWork);
        self::assertStringContainsString('Nouvelle édition de l\'œuvre existante « L\'Étranger »', $preview->message());

        $result = $this->import()->import('9782070360024');

        self::assertSame($work, $result->edition?->getWork());
        self::assertCount(2, $work->getEditions()); // l'édition de test + la nouvelle
        self::assertSame('L\'Étranger', $work->getTitle()); // le titre local n'est pas touché
    }

    public function testMissingFieldsMarkTheEditionAsIncomplete(): void
    {
        $this->openLibrary['9782070360024'] = ['title' => 'L\'étranger', 'authors' => [['name' => 'Albert Camus']]];

        $result = $this->import()->import('9782070360024');

        self::assertSame(ImportStatus::Incomplete, $result->status);
        self::assertTrue($result->edition?->isIncomplete());
        self::assertNull($result->edition?->getPublisher()); // laissé vide, rien d'inventé
        self::assertSame('Champs manquants : éditeur, année, nombre de pages.', $result->message());
    }

    public function testUnknownIsbnIsReportedAndNothingIsCreated(): void
    {
        $result = $this->import()->preview('9782070360024');

        self::assertSame(ImportStatus::NotFound, $result->status);
        $this->expectException(BusinessRuleException::class);
        $this->import()->import('9782070360024');
    }

    public function testInvalidIsbnIsRejectedWithoutCallingOpenLibrary(): void
    {
        self::assertSame(ImportStatus::Invalid, $this->import()->preview('9782070360025')->status);
        self::assertSame(0, $this->httpCalls);
    }

    public function testExistingIsbnWithDifferentDataIsNeverOverwritten(): void
    {
        $edition = $this->existingEdition('9782070360024', 'Folio', 1972, 190);
        $this->openLibrary['9782070360024'] = self::CAMUS;

        $result = $this->import()->preview('9782070360024');

        self::assertSame(ImportStatus::Conflict, $result->status);
        self::assertSame(['title', 'authors', 'publisher', 'year', 'pageCount', 'coverUrl'], array_keys($result->differences));
        self::assertSame(['label' => 'Éditeur', 'local' => 'Folio', 'remote' => 'Gallimard'], $result->differences['publisher']);
        self::assertSame('Folio', $this->reload($edition)->getPublisher(), 'L\'aperçu ne modifie rien.');

        $this->expectException(BusinessRuleException::class);
        $this->import()->import('9782070360024');
    }

    public function testLibrarianChoosesFieldByFieldWhatToTakeFromOpenLibrary(): void
    {
        $edition = $this->existingEdition('9782070360024', 'Folio', 1972, 190);
        $this->openLibrary['9782070360024'] = self::CAMUS;

        $after = $this->import()->applyRemoteValues($edition, ['year', 'coverUrl']);

        $this->reload($edition);
        self::assertSame(1971, $edition->getYear());                                // repris
        self::assertSame('https://covers.openlibrary.org/b/id/1-M.jpg', $edition->getCoverUrl()); // repris
        self::assertSame('Folio', $edition->getPublisher());                        // gardé
        self::assertSame(190, $edition->getPageCount());                            // gardé
        self::assertArrayNotHasKey('year', $after->differences);
        self::assertArrayHasKey('publisher', $after->differences);
    }

    public function testBatchReportsEachLineAndUsesASingleRequest(): void
    {
        $this->existingEdition('9780804429573', 'Ballantine', 1985, 260);
        $this->openLibrary['9782070360024'] = self::CAMUS;
        $this->openLibrary['9782070360420'] = ['title' => 'La peste', 'authors' => [['name' => 'Albert Camus']]];
        $this->openLibrary['9780804429573'] = ['title' => 'Le livre existant', 'publishers' => [['name' => 'Ballantine']], 'publish_date' => '1985', 'number_of_pages' => 260];

        $results = $this->import()->importBatch([
            '9782070360024',     // créé
            '2-07-036042-3',     // ISBN-10 de La Peste (clé : 143 = 11 × 13) → créé, incomplet
            '978-2-07-036002-4', // même ISBN que la 1re ligne → doublon
            '9780804429573',     // déjà au catalogue → « en conflit » (titre différent), non modifié
            '9781234567897',     // valide mais inconnu → introuvable
            'pas-un-isbn',       // invalide
        ]);

        self::assertSame(
            ['created', 'incomplete', 'duplicate', 'conflict', 'not_found', 'invalid'],
            array_map(static fn ($r): string => $r->status->value, $results),
        );
        self::assertSame(1, $this->httpCalls, 'Un seul appel à Open Library pour tout le lot.');
        // Les deux romans de Camus partagent le même contributeur (pas de doublon « Albert Camus »).
        self::assertSame($results[0]->edition?->getWork()->getContributors()->first()->getContributor(),
            $results[1]->edition?->getWork()->getContributors()->first()->getContributor());
    }

    public function testOpenLibraryOutageImportsNothing(): void
    {
        $this->openLibraryDown = true;
        $before = self::getContainer()->get(EditionRepository::class)->count([]);

        try {
            $this->import()->importBatch(['9782070360024']);
            self::fail('Une panne doit être signalée.');
        } catch (OpenLibraryUnavailableException) {
        }
        self::assertSame($before, self::getContainer()->get(EditionRepository::class)->count([]));
    }

    private function existingEdition(string $isbn, string $publisher, int $year, int $pages): Edition
    {
        [$work] = $this->data->workWithCopies('Un titre local', [$this->data->talborjt]);
        $edition = $work->getEditions()->first();
        self::assertInstanceOf(Edition::class, $edition);
        $edition->setIsbn($isbn);
        $edition->setPublisher($publisher);
        $edition->setYear($year);
        $edition->setPageCount($pages);
        $this->em->flush();

        return $edition;
    }

    private function import(): CatalogImportService
    {
        return self::getContainer()->get(CatalogImportService::class);
    }
}
