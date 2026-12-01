<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\EditionRole;
use App\Enum\EditionSource;
use App\Repository\EditionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Édition : une publication précise d'une œuvre (ISBN, éditeur, année, traducteur).
 * Le prix de remplacement sert à facturer un exemplaire perdu.
 */
#[ORM\Entity(repositoryClass: EditionRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_edition_isbn', columns: ['isbn'])]
#[ORM\Index(name: 'idx_edition_incomplete', columns: ['incomplete'])]
#[UniqueEntity('isbn')]
class Edition
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** ISBN-13 normalisé (chiffres seuls). Null pour les DVD. */
    #[ORM\Column(length: 13, nullable: true)]
    #[Assert\Regex('/^\d{13}$/', message: 'ISBN-13 attendu : 13 chiffres, sans tirets.')]
    private ?string $isbn = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $publisher = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $year = null;

    #[ORM\Column(length: 8, nullable: true)]
    private ?string $language = null;

    #[ORM\Column(nullable: true)]
    private ?int $pageCount = null;

    #[ORM\Column(nullable: true)]
    private ?int $durationMinutes = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $coverUrl = null;

    /** En centimes de dirham (int, jamais de float). */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $replacementPriceCents = 0;

    #[ORM\Column(enumType: EditionSource::class, length: 16)]
    private EditionSource $source = EditionSource::Manual;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $importedAt = null;

    /** Vrai si des champs utiles manquent (ex. import Open Library partiel) → liste « fiches à compléter ». */
    #[ORM\Column]
    private bool $incomplete = false;

    /** @var Collection<int, EditionContributor> */
    #[ORM\OneToMany(targetEntity: EditionContributor::class, mappedBy: 'edition', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $contributors;

    /** @var Collection<int, Copy> */
    #[ORM\OneToMany(targetEntity: Copy::class, mappedBy: 'edition')]
    private Collection $copies;

    #[ORM\ManyToOne(inversedBy: 'editions')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private Work $work;

    public function __construct()
    {
        $this->contributors = new ArrayCollection();
        $this->copies = new ArrayCollection();
    }

    public static function create(Work $work): self
    {
        $edition = new self();
        $edition->work = $work;
        $work->getEditions()->add($edition);

        return $edition;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWork(): Work
    {
        return $this->work;
    }

    public function setWork(Work $work): void
    {
        $this->work = $work;
    }

    public function getIsbn(): ?string
    {
        return $this->isbn;
    }

    public function setIsbn(?string $isbn): void
    {
        $this->isbn = $isbn;
    }

    public function getPublisher(): ?string
    {
        return $this->publisher;
    }

    public function setPublisher(?string $publisher): void
    {
        $this->publisher = $publisher;
    }

    public function getYear(): ?int
    {
        return $this->year;
    }

    public function setYear(?int $year): void
    {
        $this->year = $year;
    }

    public function getLanguage(): ?string
    {
        return $this->language;
    }

    public function setLanguage(?string $language): void
    {
        $this->language = $language;
    }

    public function getPageCount(): ?int
    {
        return $this->pageCount;
    }

    public function setPageCount(?int $pageCount): void
    {
        $this->pageCount = $pageCount;
    }

    public function getDurationMinutes(): ?int
    {
        return $this->durationMinutes;
    }

    public function setDurationMinutes(?int $durationMinutes): void
    {
        $this->durationMinutes = $durationMinutes;
    }

    public function getCoverUrl(): ?string
    {
        return $this->coverUrl;
    }

    public function setCoverUrl(?string $coverUrl): void
    {
        $this->coverUrl = $coverUrl;
    }

    public function getReplacementPriceCents(): int
    {
        return $this->replacementPriceCents;
    }

    public function setReplacementPriceCents(int $replacementPriceCents): void
    {
        $this->replacementPriceCents = $replacementPriceCents;
    }

    public function getSource(): EditionSource
    {
        return $this->source;
    }

    public function setSource(EditionSource $source): void
    {
        $this->source = $source;
    }

    public function getImportedAt(): ?\DateTimeImmutable
    {
        return $this->importedAt;
    }

    public function setImportedAt(?\DateTimeImmutable $importedAt): void
    {
        $this->importedAt = $importedAt;
    }

    public function isIncomplete(): bool
    {
        return $this->incomplete;
    }

    public function setIncomplete(bool $incomplete): void
    {
        $this->incomplete = $incomplete;
    }

    /** @return Collection<int, EditionContributor> */
    public function getContributors(): Collection
    {
        return $this->contributors;
    }

    public function addContributor(Contributor $contributor, EditionRole $role): EditionContributor
    {
        $link = EditionContributor::create($this, $contributor, $role, $this->contributors->count() + 1);
        $this->contributors->add($link);

        return $link;
    }

    /** @return Collection<int, Copy> */
    public function getCopies(): Collection
    {
        return $this->copies;
    }

    public function __toString(): string
    {
        $details = array_filter([$this->publisher, $this->year, $this->isbn]);

        return $this->work->getTitle().($details ? ' ('.implode(', ', $details).')' : '');
    }
}
