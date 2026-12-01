<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Contributor;
use App\Entity\Edition;
use App\Entity\Work;
use App\Entity\WorkContributor;
use App\Enum\EditionSource;
use App\Enum\ImportStatus;
use App\Enum\WorkRole;
use App\Enum\WorkType;
use App\Exception\BusinessRuleException;
use App\OpenLibrary\BookData;
use App\OpenLibrary\Isbn;
use App\OpenLibrary\OpenLibraryClient;
use App\Repository\ContributorRepository;
use App\Repository\EditionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Crée des fiches à partir d'ISBN grâce à Open Library, à l'unité (aperçu → validation) ou par lot.
 *
 * Règles (DECISIONS Q5) :
 * - jamais d'écrasement silencieux : un ISBN déjà au catalogue n'est JAMAIS modifié par l'import ;
 *   s'il diffère, on liste les écarts et le bibliothécaire choisit champ par champ (applyRemoteValues) ;
 * - champ absent chez Open Library → laissé vide, édition marquée « à compléter » ;
 * - même titre + même auteur qu'une œuvre existante → nouvelle ÉDITION de cette œuvre (FRBR, Q1) ;
 * - on garde la trace : source = open_library, importedAt.
 */
final class CatalogImportService
{
    use TransactionalTrait;

    /** Champs que le bibliothécaire peut reprendre d'Open Library sur une fiche existante. */
    public const APPLICABLE_FIELDS = ['title', 'publisher', 'year', 'pageCount', 'coverUrl'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EditionRepository $editions,
        private readonly ContributorRepository $contributors,
        private readonly OpenLibraryClient $openLibrary,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Liste d'ISBN collée ou fichier CSV : un ISBN par ligne, 1re colonne si CSV (« , » ou « ; »).
     * Les lignes sans aucun chiffre (en-tête « isbn », lignes vides) sont ignorées.
     *
     * @return list<string>
     */
    public static function parseList(string $text): array
    {
        $isbns = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $cell = trim(str_getcsv(str_replace(';', ',', $line), escape: '')[0] ?? '', " \t\"'");
            if (1 === preg_match('/\d/', $cell)) {
                $isbns[] = $cell;
            }
        }

        return $isbns;
    }

    /** Ce qui se passerait pour cet ISBN, sans rien enregistrer. */
    public function preview(string $input): ImportResult
    {
        $isbn = Isbn::normalize($input);
        if (null === $isbn) {
            return new ImportResult($input, null, ImportStatus::Invalid);
        }

        return $this->analyse($input, $isbn, $this->openLibrary->findByIsbn($isbn));
    }

    /** Choix « Créer une nouvelle œuvre » à l'aperçu (sinon : l'id de l'œuvre à laquelle rattacher). */
    public const NEW_WORK = 'new';

    /**
     * Crée l'œuvre (ou réutilise l'existante), l'édition et les contributeurs.
     *
     * @param string|null $workChoice obligatoire si des œuvres du même auteur ont un autre titre (traduction ?) :
     *                                l'id d'une de ces œuvres (« Rattacher à cette œuvre ») ou self::NEW_WORK
     */
    public function import(string $input, ?string $workChoice = null): ImportResult
    {
        $preview = $this->preview($input);
        if (ImportStatus::New !== $preview->status) {
            throw new BusinessRuleException(sprintf('Import impossible : %s', $preview->status->label()));
        }

        $attachTo = null;
        if ($preview->needsWorkChoice()) {
            if (self::NEW_WORK !== $workChoice) {
                foreach ($preview->candidates as $candidate) {
                    if ((string) $candidate->getId() === $workChoice) {
                        $attachTo = $candidate;
                    }
                }
                if (null === $attachTo) {
                    throw new BusinessRuleException('Choisissez : rattacher à une œuvre existante du même auteur, ou créer une nouvelle œuvre.');
                }
            }
        }

        return $this->transactional(fn (): ImportResult => $this->create($preview, $attachTo));
    }

    /**
     * Import par lot : une seule série de requêtes à Open Library, puis un résultat par ligne.
     * Les ISBN déjà au catalogue ne sont jamais modifiés (statut « identique » ou « en conflit »).
     *
     * @param list<string> $inputs
     *
     * @return list<ImportResult>
     */
    public function importBatch(array $inputs): array
    {
        $seen = [];
        $valid = [];
        foreach ($inputs as $input) {
            $isbn = Isbn::normalize($input);
            if (null !== $isbn && !isset($seen[$isbn])) {
                $seen[$isbn] = true;
                $valid[] = $isbn;
            }
        }
        $books = [] === $valid ? [] : $this->openLibrary->findByIsbns($valid);

        $results = [];
        $done = [];
        foreach ($inputs as $input) {
            $isbn = Isbn::normalize($input);
            if (null === $isbn) {
                $results[] = new ImportResult($input, null, ImportStatus::Invalid);
                continue;
            }
            if (isset($done[$isbn])) {
                $results[] = new ImportResult($input, $isbn, ImportStatus::Duplicate);
                continue;
            }
            $done[$isbn] = true;

            $analysis = $this->analyse($input, $isbn, $books[$isbn] ?? null);
            if ($analysis->needsWorkChoice()) {
                // Traduction possible d'une œuvre déjà au catalogue : on ne crée RIEN, le bibliothécaire décidera.
                $results[] = new ImportResult($input, $isbn, ImportStatus::ToReview, $analysis->book, null, null, [], $analysis->candidates);
                continue;
            }
            $results[] = ImportStatus::New === $analysis->status
                ? $this->transactional(fn (): ImportResult => $this->create($analysis))
                : $analysis;
        }

        return $results;
    }

    /**
     * Le bibliothécaire a comparé et choisi : on reprend les valeurs d'Open Library pour CES champs seulement.
     *
     * @param list<string> $fields
     */
    public function applyRemoteValues(Edition $edition, array $fields): ImportResult
    {
        $isbn = $edition->getIsbn() ?? throw new BusinessRuleException('Cette édition n\'a pas d\'ISBN.');
        $book = $this->openLibrary->findByIsbn($isbn) ?? throw new BusinessRuleException('ISBN introuvable sur Open Library.');

        $this->transactional(function () use ($edition, $book, $fields): void {
            foreach (array_intersect($fields, self::APPLICABLE_FIELDS) as $field) {
                match ($field) {
                    'title' => null !== $book->title ? $edition->getWork()->setTitle($book->title) : null,
                    'publisher' => $edition->setPublisher($book->publisher),
                    'year' => $edition->setYear($book->year),
                    'pageCount' => $edition->setPageCount($book->pageCount),
                    'coverUrl' => $edition->setCoverUrl($book->coverUrl),
                };
            }
            $edition->setImportedAt($this->clock->now());
        });

        return $this->analyse($isbn, $isbn, $book);
    }

    private function analyse(string $input, string $isbn, ?BookData $book): ImportResult
    {
        $existing = $this->editions->findOneBy(['isbn' => $isbn]);
        if (null === $book) {
            return new ImportResult($input, $isbn, ImportStatus::NotFound, null, $existing);
        }
        if (null !== $existing) {
            $differences = $this->differences($existing, $book);

            return new ImportResult($input, $isbn, [] === $differences ? ImportStatus::Existing : ImportStatus::Conflict, $book, $existing, null, $differences);
        }

        $matched = $this->findMatchingWork($book);

        return new ImportResult($input, $isbn, ImportStatus::New, $book, null, $matched, [], null === $matched ? $this->findWorksBySameAuthor($book) : []);
    }

    private function create(ImportResult $preview, ?Work $attachTo = null): ImportResult
    {
        $book = $preview->book ?? throw new \LogicException('Aperçu sans données.');

        $work = $attachTo ?? $preview->matchedWork;
        if (null === $work) {
            $work = Work::create($book->title ?? sprintf('Titre inconnu (ISBN %s)', $preview->isbn), WorkType::Book);
            foreach ($book->authors as $name) {
                $work->addContributor($this->contributor($name), WorkRole::Author);
            }
            $this->em->persist($work);
        }

        $edition = Edition::create($work);
        $edition->setIsbn($preview->isbn);
        $edition->setPublisher($book->publisher);
        $edition->setYear($book->year);
        $edition->setPageCount($book->pageCount);
        $edition->setCoverUrl($book->coverUrl);
        $edition->setSource(EditionSource::OpenLibrary);
        $edition->setImportedAt($this->clock->now());
        $edition->setIncomplete(!$book->isComplete());
        $this->em->persist($edition);
        $this->em->flush(); // visible pour la ligne suivante d'un lot (2 éditions d'une même œuvre)

        return new ImportResult($preview->input, $preview->isbn, $book->isComplete() ? ImportStatus::Created : ImportStatus::Incomplete, $book, $edition, $attachTo ?? $preview->matchedWork);
    }

    /**
     * Œuvres d'un des auteurs du livre (titre différent : traduction ? DECISIONS Q1/D22).
     * Noms comparés sans espaces, points, accents ni casse : « J.R.R. Tolkien » = « J. R. R. Tolkien ».
     *
     * @return list<Work>
     */
    private function findWorksBySameAuthor(BookData $book): array
    {
        $works = [];
        foreach ($book->authors as $author) {
            $words = preg_split('/[\s.]+/', trim($author), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
            $lastName = end($words);
            if (false === $lastName || mb_strlen($lastName) < 2) {
                continue;
            }
            $links = $this->em->createQueryBuilder()
                ->select('wc', 'c', 'w')
                ->from(WorkContributor::class, 'wc')
                ->join('wc.contributor', 'c')
                ->join('wc.work', 'w')
                ->where('c.fullName LIKE :lastName')
                ->andWhere('wc.role IN (:roles)')
                ->setParameter('lastName', '%'.addcslashes($lastName, '%_').'%')
                ->setParameter('roles', [WorkRole::Author, WorkRole::Scriptwriter, WorkRole::Artist])
                ->getQuery()
                ->getResult();
            foreach ($links as $link) {
                if (self::personKey($link->getContributor()->getFullName()) === self::personKey($author)) {
                    $works[$link->getWork()->getId()] = $link->getWork();
                }
            }
        }
        usort($works, static fn (Work $a, Work $b): int => strcmp($a->getTitle(), $b->getTitle()));

        return $works;
    }

    /** Clé de comparaison d'un nom de personne : lettres seulement, sans accents ni casse. */
    private static function personKey(string $name): string
    {
        return (string) preg_replace('/[^a-z]/', '', self::comparable($name));
    }

    /**
     * Œuvre existante avec le même titre ET le même auteur (comparaison MySQL insensible à la casse
     * et aux accents : « L'étranger » = « L'Étranger »).
     */
    private function findMatchingWork(BookData $book): ?Work
    {
        if (null === $book->title || [] === $book->authors) {
            return null;
        }

        return $this->em->createQueryBuilder()
            ->select('w')
            ->from(Work::class, 'w')
            ->join('w.contributors', 'wc')
            ->join('wc.contributor', 'c')
            ->where('w.title = :title')
            ->andWhere('c.fullName = :author')
            ->setParameter('title', self::normalizeQuotes($book->title))
            ->setParameter('author', $book->authors[0])
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return array<string, array{label: string, local: string, remote: string}> */
    private function differences(Edition $edition, BookData $book): array
    {
        $work = $edition->getWork();
        $authors = implode(', ', array_map(
            static fn (WorkContributor $wc): string => $wc->getContributor()->getFullName(),
            $work->getContributors()->toArray(),
        ));
        $candidates = [
            'title' => ['Titre', $work->getTitle(), $book->title],
            'authors' => ['Auteur(s)', $authors, [] === $book->authors ? null : implode(', ', $book->authors)],
            'publisher' => ['Éditeur', $edition->getPublisher(), $book->publisher],
            'year' => ['Année', $edition->getYear(), $book->year],
            'pageCount' => ['Pages', $edition->getPageCount(), $book->pageCount],
            'coverUrl' => ['Couverture', $edition->getCoverUrl(), $book->coverUrl],
        ];

        $differences = [];
        foreach ($candidates as $field => [$label, $local, $remote]) {
            // Open Library muet sur ce champ : rien à proposer (on ne vide jamais une valeur locale).
            if (null === $remote) {
                continue;
            }
            if (self::comparable((string) $local) !== self::comparable((string) $remote)) {
                $differences[$field] = ['label' => $label, 'local' => (string) ($local ?? ''), 'remote' => (string) $remote];
            }
        }

        return $differences;
    }

    private function contributor(string $fullName): Contributor
    {
        $contributor = $this->contributors->findOneBy(['fullName' => $fullName]);
        if (null === $contributor) {
            $contributor = Contributor::create($fullName);
            $this->em->persist($contributor);
        }

        return $contributor;
    }

    private static function normalizeQuotes(string $text): string
    {
        return str_replace(['’', '‘', 'ʼ'], "'", $text);
    }

    /** Pour comparer sans tenir compte de la casse, des accents ni des apostrophes typographiques. */
    private static function comparable(string $text): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT', self::normalizeQuotes(trim($text)));

        return strtolower(false === $ascii ? $text : $ascii);
    }
}
