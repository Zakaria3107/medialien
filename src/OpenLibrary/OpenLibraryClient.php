<?php

declare(strict_types=1);

namespace App\OpenLibrary;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Interroge l'API « Books » d'Open Library :
 *   GET https://openlibrary.org/api/books?bibkeys=ISBN:a,ISBN:b&format=json&jscmd=data
 * Plusieurs ISBN par requête (lot), délai de 5 s (client « open_library.client »), et cache
 * (1 jour si trouvé, 1 heure si introuvable) pour ne pas réinterroger l'API à chaque aperçu.
 */
final class OpenLibraryClient
{
    /** Nombre d'ISBN par requête HTTP. */
    public const BATCH_SIZE = 50;
    private const CACHE_FOUND_SECONDS = 86400;
    private const CACHE_NOT_FOUND_SECONDS = 3600;

    public function __construct(
        private readonly HttpClientInterface $openLibraryClient,
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    public function findByIsbn(string $isbn13): ?BookData
    {
        return $this->findByIsbns([$isbn13])[$isbn13];
    }

    /**
     * @param list<string> $isbns ISBN-13 déjà normalisés (voir Isbn::normalize)
     *
     * @return array<string, BookData|null> null = introuvable sur Open Library
     *
     * @throws OpenLibraryUnavailableException
     */
    public function findByIsbns(array $isbns): array
    {
        $results = [];
        $toFetch = [];
        foreach (array_values(array_unique($isbns)) as $isbn) {
            $item = $this->cache->getItem('openlibrary_'.$isbn);
            if ($item->isHit()) {
                $cached = $item->get();
                $results[$isbn] = $cached instanceof BookData ? $cached : null;
            } else {
                $toFetch[] = $isbn;
            }
        }

        foreach (array_chunk($toFetch, self::BATCH_SIZE) as $chunk) {
            $payload = $this->request($chunk);
            foreach ($chunk as $isbn) {
                $data = $payload['ISBN:'.$isbn] ?? null;
                $book = \is_array($data) ? BookData::fromApi($isbn, $data) : null;
                $results[$isbn] = $book;

                $item = $this->cache->getItem('openlibrary_'.$isbn);
                $item->set($book ?? false);
                $item->expiresAfter(null !== $book ? self::CACHE_FOUND_SECONDS : self::CACHE_NOT_FOUND_SECONDS);
                $this->cache->save($item);
            }
        }

        return $results;
    }

    /**
     * @param list<string> $isbns
     *
     * @return array<string, mixed>
     */
    private function request(array $isbns): array
    {
        try {
            $response = $this->openLibraryClient->request('GET', '/api/books', ['query' => [
                'bibkeys' => implode(',', array_map(static fn (string $i): string => 'ISBN:'.$i, $isbns)),
                'format' => 'json',
                'jscmd' => 'data',
            ]]);

            return $response->toArray(); // lève une exception si statut ≠ 2xx ou JSON invalide
        } catch (HttpException $e) {
            throw new OpenLibraryUnavailableException('Open Library ne répond pas pour le moment ('.$e->getMessage().'). Réessayez plus tard.', 0, $e);
        } catch (\JsonException $e) {
            throw new OpenLibraryUnavailableException('Réponse illisible d\'Open Library.', 0, $e);
        }
    }
}
