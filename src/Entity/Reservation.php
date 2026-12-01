<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ReservationStatus;
use App\Repository\ReservationRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Réservation d'une ŒUVRE (pas d'une édition) par un adhérent, à retirer sur pickupSite.
 * La file d'attente est commune aux deux sites : ordre = createdAt, puis id.
 */
#[ORM\Entity(repositoryClass: ReservationRepository::class)]
#[ORM\Index(name: 'idx_reservation_queue', columns: ['work_id', 'status', 'created_at'])]
#[ORM\Index(name: 'idx_reservation_member', columns: ['member_id', 'status'])]
class Reservation
{
    /** Durée de mise de côté après passage en « prête » (DECISIONS Q3). */
    public const HOLD_DAYS = 5;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Work $work;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Member $member;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Site $pickupSite;

    #[ORM\Column(enumType: ReservationStatus::class, length: 16)]
    private ReservationStatus $status = ReservationStatus::Waiting;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** Exemplaire affecté (en transit vers le site de retrait, ou mis de côté). */
    #[ORM\ManyToOne]
    private ?Copy $assignedCopy = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $readyAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $holdUntil = null;

    /** Date de fin (honorée, annulée, expirée). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    public static function create(Work $work, Member $member, Site $pickupSite, \DateTimeImmutable $createdAt): self
    {
        $reservation = new self();
        $reservation->work = $work;
        $reservation->member = $member;
        $reservation->pickupSite = $pickupSite;
        $reservation->createdAt = $createdAt;

        return $reservation;
    }

    /** Active = encore dans la file ou en attente de retrait. */
    public function isActive(): bool
    {
        return \in_array($this->status, [ReservationStatus::Waiting, ReservationStatus::Ready], true);
    }

    /** Un exemplaire est réservé pour cet adhérent mais pas encore arrivé sur le site de retrait. */
    public function assignCopy(Copy $copy): void
    {
        $this->assignedCopy = $copy;
    }

    public function markReady(Copy $copy, \DateTimeImmutable $now): void
    {
        $this->assignedCopy = $copy;
        $this->status = ReservationStatus::Ready;
        $this->readyAt = $now;
        $this->holdUntil = $now->modify('+'.self::HOLD_DAYS.' days');
    }

    public function close(ReservationStatus $status, \DateTimeImmutable $now): void
    {
        $this->status = $status;
        $this->closedAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWork(): Work
    {
        return $this->work;
    }

    public function getMember(): Member
    {
        return $this->member;
    }

    public function getPickupSite(): Site
    {
        return $this->pickupSite;
    }

    public function getStatus(): ReservationStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getAssignedCopy(): ?Copy
    {
        return $this->assignedCopy;
    }

    public function getReadyAt(): ?\DateTimeImmutable
    {
        return $this->readyAt;
    }

    public function getHoldUntil(): ?\DateTimeImmutable
    {
        return $this->holdUntil;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function __toString(): string
    {
        return $this->work->getTitle().' — '.$this->member->getCardNumber();
    }
}
