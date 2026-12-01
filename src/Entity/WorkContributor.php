<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\WorkRole;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Lien œuvre ↔ contributeur, avec un rôle (auteur, scénariste…) et une position (ordre des co-auteurs). */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_work_contributor_role', columns: ['work_id', 'contributor_id', 'role'])]
class WorkContributor
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'contributors')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private Work $work;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private Contributor $contributor;

    #[ORM\Column(enumType: WorkRole::class, length: 16)]
    private WorkRole $role = WorkRole::Author;

    #[ORM\Column(type: 'smallint')]
    #[Assert\Positive]
    private int $position = 1;

    public static function create(Work $work, Contributor $contributor, WorkRole $role, int $position): self
    {
        $link = new self();
        $link->work = $work;
        $link->contributor = $contributor;
        $link->role = $role;
        $link->position = $position;

        return $link;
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

    public function getContributor(): Contributor
    {
        return $this->contributor;
    }

    public function setContributor(Contributor $contributor): void
    {
        $this->contributor = $contributor;
    }

    public function getRole(): WorkRole
    {
        return $this->role;
    }

    public function setRole(WorkRole $role): void
    {
        $this->role = $role;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }

    public function __toString(): string
    {
        return $this->contributor->getFullName().' ('.$this->role->label().')';
    }
}
