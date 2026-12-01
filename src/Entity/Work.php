<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\WorkRole;
use App\Enum\WorkType;
use App\Repository\WorkRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Œuvre : le contenu intellectuel (« L'Étranger »), indépendamment de ses éditions.
 * C'est une œuvre que l'adhérent réserve, pas une édition.
 */
#[ORM\Entity(repositoryClass: WorkRepository::class)]
#[ORM\Index(name: 'idx_work_title', columns: ['title'])]
class Work
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 8, nullable: true)]
    private ?string $originalLanguage = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $year = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $summary = null;

    /** @var Collection<int, WorkContributor> */
    #[ORM\OneToMany(targetEntity: WorkContributor::class, mappedBy: 'work', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $contributors;

    /** @var Collection<int, Edition> */
    #[ORM\OneToMany(targetEntity: Edition::class, mappedBy: 'work')]
    private Collection $editions;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $title = '';

    #[ORM\Column(enumType: WorkType::class, length: 16)]
    private WorkType $type = WorkType::Book;

    public function __construct()
    {
        $this->contributors = new ArrayCollection();
        $this->editions = new ArrayCollection();
    }

    public static function create(string $title, WorkType $type): self
    {
        $work = new self();
        $work->title = $title;
        $work->type = $type;

        return $work;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function getType(): WorkType
    {
        return $this->type;
    }

    public function setType(WorkType $type): void
    {
        $this->type = $type;
    }

    public function getOriginalLanguage(): ?string
    {
        return $this->originalLanguage;
    }

    public function setOriginalLanguage(?string $originalLanguage): void
    {
        $this->originalLanguage = $originalLanguage;
    }

    public function getYear(): ?int
    {
        return $this->year;
    }

    public function setYear(?int $year): void
    {
        $this->year = $year;
    }

    public function getSummary(): ?string
    {
        return $this->summary;
    }

    public function setSummary(?string $summary): void
    {
        $this->summary = $summary;
    }

    /** @return Collection<int, WorkContributor> */
    public function getContributors(): Collection
    {
        return $this->contributors;
    }

    /** Ajoute un contributeur en fin de liste (la position garde l'ordre des co-auteurs). */
    public function addContributor(Contributor $contributor, WorkRole $role): WorkContributor
    {
        $link = WorkContributor::create($this, $contributor, $role, $this->contributors->count() + 1);
        $this->contributors->add($link);

        return $link;
    }

    public function removeContributor(WorkContributor $link): void
    {
        $this->contributors->removeElement($link);
    }

    /** « Goscinny, Uderzo » : noms des créateurs dans l'ordre. */
    public function getCreatorsLabel(): string
    {
        return implode(', ', $this->contributors->map(
            static fn (WorkContributor $c): string => $c->getContributor()->getFullName()
        )->toArray());
    }

    /** @return Collection<int, Edition> */
    public function getEditions(): Collection
    {
        return $this->editions;
    }

    public function __toString(): string
    {
        return $this->title;
    }
}
