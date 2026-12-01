<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\FineStatus;
use App\Enum\FineType;
use App\Repository\FineRepository;
use Doctrine\ORM\Mapping as ORM;

/** Pénalité due par un adhérent : retard, perte ou dégradation. Montant en centimes. */
#[ORM\Entity(repositoryClass: FineRepository::class)]
#[ORM\Index(name: 'idx_fine_member_status', columns: ['member_id', 'status'])]
class Fine
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Member $member;

    #[ORM\ManyToOne]
    private ?Loan $loan = null;

    #[ORM\Column(enumType: FineType::class, length: 16)]
    private FineType $type;

    #[ORM\Column]
    private int $amountCents;

    #[ORM\Column(enumType: FineStatus::class, length: 16)]
    private FineStatus $status = FineStatus::Unpaid;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** Date de paiement ou d'annulation. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $settledAt = null;

    public static function create(Member $member, ?Loan $loan, FineType $type, int $amountCents, \DateTimeImmutable $createdAt): self
    {
        if ($amountCents <= 0) {
            throw new \InvalidArgumentException('Le montant d\'une pénalité doit être positif.');
        }

        $fine = new self();
        $fine->member = $member;
        $fine->loan = $loan;
        $fine->type = $type;
        $fine->amountCents = $amountCents;
        $fine->createdAt = $createdAt;

        return $fine;
    }

    public function settle(FineStatus $status, \DateTimeImmutable $now): void
    {
        $this->status = $status;
        $this->settledAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMember(): Member
    {
        return $this->member;
    }

    public function getLoan(): ?Loan
    {
        return $this->loan;
    }

    public function getType(): FineType
    {
        return $this->type;
    }

    public function getAmountCents(): int
    {
        return $this->amountCents;
    }

    public function getStatus(): FineStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getSettledAt(): ?\DateTimeImmutable
    {
        return $this->settledAt;
    }

    public function __toString(): string
    {
        return $this->type->label().' — '.number_format($this->amountCents / 100, 2, ',', ' ').' MAD';
    }
}
