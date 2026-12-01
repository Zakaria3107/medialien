<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\EditionRole;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Lien édition ↔ contributeur : le traducteur ou l'illustrateur dépend de l'édition, pas de l'œuvre. */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_edition_contributor_role', columns: ['edition_id', 'contributor_id', 'role'])]
class EditionContributor
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'contributors')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private Edition $edition;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private Contributor $contributor;

    #[ORM\Column(enumType: EditionRole::class, length: 16)]
    private EditionRole $role = EditionRole::Translator;

    #[ORM\Column(type: 'smallint')]
    #[Assert\Positive]
    private int $position = 1;

    public static function create(Edition $edition, Contributor $contributor, EditionRole $role, int $position): self
    {
        $link = new self();
        $link->edition = $edition;
        $link->contributor = $contributor;
        $link->role = $role;
        $link->position = $position;

        return $link;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEdition(): Edition
    {
        return $this->edition;
    }

    public function setEdition(Edition $edition): void
    {
        $this->edition = $edition;
    }

    public function getContributor(): Contributor
    {
        return $this->contributor;
    }

    public function setContributor(Contributor $contributor): void
    {
        $this->contributor = $contributor;
    }

    public function getRole(): EditionRole
    {
        return $this->role;
    }

    public function setRole(EditionRole $role): void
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
