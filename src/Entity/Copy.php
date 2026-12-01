<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CopyStatus;
use App\Repository\CopyRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Exemplaire : l'objet physique, identifié par son code-barres.
 * homeSite = site propriétaire ; currentSite = où il se trouve en ce moment.
 */
#[ORM\Entity(repositoryClass: CopyRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_copy_barcode', columns: ['barcode'])]
#[ORM\Index(name: 'idx_copy_status', columns: ['status'])]
#[UniqueEntity('barcode')]
class Copy
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'copies')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private Edition $edition;

    #[ORM\Column(length: 32)]
    #[Assert\NotBlank]
    private string $barcode = '';

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private Site $homeSite;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private Site $currentSite;

    #[ORM\Column(enumType: CopyStatus::class, length: 16)]
    private CopyStatus $status = CopyStatus::Available;

    public static function create(Edition $edition, string $barcode, Site $homeSite): self
    {
        $copy = new self();
        $copy->edition = $edition;
        $copy->barcode = $barcode;
        $copy->homeSite = $homeSite;
        $copy->currentSite = $homeSite;
        $edition->getCopies()->add($copy);

        return $copy;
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

    public function getWork(): Work
    {
        return $this->edition->getWork();
    }

    public function getBarcode(): string
    {
        return $this->barcode;
    }

    public function setBarcode(string $barcode): void
    {
        $this->barcode = $barcode;
    }

    public function getHomeSite(): Site
    {
        return $this->homeSite;
    }

    /** À la création, l'exemplaire se trouve sur son site d'origine. */
    public function setHomeSite(Site $homeSite): void
    {
        $this->homeSite = $homeSite;
        if (!isset($this->currentSite)) {
            $this->currentSite = $homeSite;
        }
    }

    public function getCurrentSite(): Site
    {
        return $this->currentSite;
    }

    public function setCurrentSite(Site $currentSite): void
    {
        $this->currentSite = $currentSite;
    }

    public function getStatus(): CopyStatus
    {
        return $this->status;
    }

    public function setStatus(CopyStatus $status): void
    {
        $this->status = $status;
    }

    public function __toString(): string
    {
        return $this->barcode.' — '.$this->edition->getWork()->getTitle();
    }
}
