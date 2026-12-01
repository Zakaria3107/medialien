<?php

declare(strict_types=1);

namespace App\Tests\OpenLibrary;

use App\OpenLibrary\OpenLibraryClient;
use App\OpenLibrary\OpenLibraryUnavailableException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Client Open Library testé SANS réseau : les réponses sont simulées par MockHttpClient. */
final class OpenLibraryClientTest extends TestCase
{
    /** Réponse type de « jscmd=data » (forme réelle, contenu abrégé). */
    private const COMPLETE = [
        'ISBN:9782070360024' => [
            'url' => 'https://openlibrary.org/books/OL7376766M/L%27%C3%A9tranger',
            'title' => 'L\'étranger',
            'authors' => [['url' => 'https://openlibrary.org/authors/OL124171A', 'name' => 'Albert Camus']],
            'publishers' => [['name' => 'Gallimard']],
            'publish_date' => '1971',
            'number_of_pages' => 186,
            'cover' => ['small' => 'https://covers.openlibrary.org/b/id/1-S.jpg', 'medium' => 'https://covers.openlibrary.org/b/id/1-M.jpg'],
        ],
    ];

    /** @var list<string> */
    private array $requestedUrls = [];

    public function testCompleteResponseIsMapped(): void
    {
        $book = $this->client([self::COMPLETE])->findByIsbn('9782070360024');

        self::assertNotNull($book);
        self::assertSame('L\'étranger', $book->title);
        self::assertSame(['Albert Camus'], $book->authors);
        self::assertSame('Gallimard', $book->publisher);
        self::assertSame(1971, $book->year);
        self::assertSame(186, $book->pageCount);
        self::assertSame('https://covers.openlibrary.org/b/id/1-M.jpg', $book->coverUrl);
        self::assertTrue($book->isComplete());
        self::assertSame('https://openlibrary.org/api/books?bibkeys=ISBN:9782070360024&format=json&jscmd=data', urldecode($this->requestedUrls[0]));
    }

    public function testIncompleteResponseListsMissingFields(): void
    {
        $book = $this->client([['ISBN:9782070360024' => ['title' => 'L\'étranger', 'publish_date' => 'Mai 1972', 'authors' => []]]])
            ->findByIsbn('9782070360024');

        self::assertNotNull($book);
        self::assertSame(1972, $book->year); // année extraite d'une date libre
        self::assertSame(['auteur(s)', 'éditeur', 'nombre de pages'], $book->missingFields());
        self::assertFalse($book->isComplete());
    }

    public function testEmptyResponseMeansNotFound(): void
    {
        self::assertNull($this->client([[]])->findByIsbn('9782070360024'));
    }

    public function testNetworkErrorRaisesAClearException(): void
    {
        $client = new OpenLibraryClient(new MockHttpClient(new MockResponse('', ['error' => 'Connexion refusée'])), new ArrayAdapter());

        $this->expectException(OpenLibraryUnavailableException::class);
        $this->expectExceptionMessage('Open Library ne répond pas');
        $client->findByIsbn('9782070360024');
    }

    public function testServerErrorRaisesAClearException(): void
    {
        $client = new OpenLibraryClient(new MockHttpClient(new MockResponse('Service Unavailable', ['http_code' => 503])), new ArrayAdapter());

        $this->expectException(OpenLibraryUnavailableException::class);
        $client->findByIsbn('9782070360024');
    }

    public function testSeveralIsbnsAreFetchedInOneRequestThenServedFromCache(): void
    {
        $client = $this->client([self::COMPLETE]);

        $results = $client->findByIsbns(['9782070360024', '9780804429573', '9782070360024']);

        self::assertCount(1, $this->requestedUrls, 'Une seule requête HTTP pour tout le lot.');
        self::assertSame('https://openlibrary.org/api/books?bibkeys=ISBN:9782070360024,ISBN:9780804429573&format=json&jscmd=data', urldecode($this->requestedUrls[0]));
        self::assertNotNull($results['9782070360024']);
        self::assertNull($results['9780804429573']); // absent de la réponse = introuvable

        $again = $client->findByIsbns(['9782070360024', '9780804429573']);
        self::assertCount(1, $this->requestedUrls, 'Deuxième appel servi par le cache, trouvé comme introuvable.');
        self::assertSame('Gallimard', $again['9782070360024']?->publisher);
        self::assertNull($again['9780804429573']);
    }

    public function testLargeBatchesAreSplitIntoChunksOf50(): void
    {
        $isbns = array_map(static fn (int $i): string => sprintf('97820700%05d', $i), range(1, 120));
        $client = $this->client([[], [], []]);

        $client->findByIsbns($isbns);

        self::assertCount(3, $this->requestedUrls); // 50 + 50 + 20
    }

    /** @param list<array<string, mixed>> $payloads réponses JSON successives */
    private function client(array $payloads): OpenLibraryClient
    {
        $responses = function (string $method, string $url) use (&$payloads): MockResponse {
            $this->requestedUrls[] = $url;

            return new MockResponse(json_encode(array_shift($payloads) ?? [], \JSON_THROW_ON_ERROR));
        };

        return new OpenLibraryClient(new MockHttpClient($responses, 'https://openlibrary.org'), new ArrayAdapter());
    }
}
