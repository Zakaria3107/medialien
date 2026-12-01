<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ContributorRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Une personne qui contribue à une œuvre ou à une édition (auteur, traducteur…). */
#[ORM\Entity(repositoryClass: ContributorRepository::class)]
#[ORM\Index(name: 'idx_contributor_name', columns: ['full_name'])]
class Contributor
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $fullName = '';

    public static function create(string $fullName): self
    {
        $contributor = new self();
        $contributor->fullName = $fullName;

        return $contributor;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFullName(): string
    {
        return $this->fullName;
    }

    public function setFullName(string $fullName): void
    {
        $this->fullName = $fullName;
    }

    public function __toString(): string
    {
        return $this->fullName;
    }
}
