<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use App\Repository\TransferRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Déplacement d'un exemplaire d'un site à l'autre : pour servir une réservation,
 * ou pour le ramener sur son site d'origine après un retour ailleurs.
 */
#[ORM\Entity(repositoryClass: TransferRepository::class)]
#[ORM\Index(name: 'idx_transfer_status', columns: ['status', 'to_site_id'])]
class Transfer
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Copy $copy;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Site $fromSite;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Site $toSite;

    #[ORM\Column(enumType: TransferReason::class, length: 16)]
    private TransferReason $reason;

    #[ORM\Column(enumType: TransferStatus::class, length: 16)]
    private TransferStatus $status = TransferStatus::InTransit;

    #[ORM\Column]
    private \DateTimeImmutable $sentAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $receivedAt = null;

    /** Réservation servie par ce transfert (si reason = reservation). */
    #[ORM\ManyToOne]
    private ?Reservation $reservation = null;

    public static function create(
        Copy $copy,
        Site $fromSite,
        Site $toSite,
        TransferReason $reason,
        \DateTimeImmutable $sentAt,
        ?Reservation $reservation = null,
    ): self {
        $transfer = new self();
        $transfer->copy = $copy;
        $transfer->fromSite = $fromSite;
        $transfer->toSite = $toSite;
        $transfer->reason = $reason;
        $transfer->sentAt = $sentAt;
        $transfer->reservation = $reservation;

        return $transfer;
    }

    public function markReceived(\DateTimeImmutable $now): void
    {
        $this->status = TransferStatus::Received;
        $this->receivedAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCopy(): Copy
    {
        return $this->copy;
    }

    public function getFromSite(): Site
    {
        return $this->fromSite;
    }

    public function getToSite(): Site
    {
        return $this->toSite;
    }

    public function getReason(): TransferReason
    {
        return $this->reason;
    }

    public function getStatus(): TransferStatus
    {
        return $this->status;
    }

    public function getSentAt(): \DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function getReceivedAt(): ?\DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function getReservation(): ?Reservation
    {
        return $this->reservation;
    }

    public function __toString(): string
    {
        return $this->copy->getBarcode().' : '.$this->fromSite->getName().' → '.$this->toSite->getName();
    }
}
