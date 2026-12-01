<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\LoanRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Prêt d'un exemplaire à un adhérent. « En cours » tant que returnedAt est null.
 * Créé uniquement par LoanService (les règles y sont vérifiées).
 */
#[ORM\Entity(repositoryClass: LoanRepository::class)]
#[ORM\Index(name: 'idx_loan_member_open', columns: ['member_id', 'returned_at'])]
#[ORM\Index(name: 'idx_loan_copy_open', columns: ['copy_id', 'returned_at'])]
#[ORM\Index(name: 'idx_loan_due', columns: ['due_at'])]
class Loan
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
    private Member $member;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Site $loanSite;

    #[ORM\Column]
    private \DateTimeImmutable $loanedAt;

    #[ORM\Column]
    private \DateTimeImmutable $dueAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $returnedAt = null;

    #[ORM\ManyToOne]
    private ?Site $returnSite = null;

    #[ORM\Column(type: 'smallint')]
    private int $renewCount = 0;

    public static function create(Copy $copy, Member $member, Site $loanSite, \DateTimeImmutable $loanedAt, \DateTimeImmutable $dueAt): self
    {
        $loan = new self();
        $loan->copy = $copy;
        $loan->member = $member;
        $loan->loanSite = $loanSite;
        $loan->loanedAt = $loanedAt;
        $loan->dueAt = $dueAt;

        return $loan;
    }

    public function isOpen(): bool
    {
        return null === $this->returnedAt;
    }

    /** Jours de retard à une date donnée (0 si à l'heure). Compté en jours calendaires. */
    public function daysLateAt(\DateTimeImmutable $date): int
    {
        $due = $this->dueAt->setTime(0, 0);
        $day = $date->setTime(0, 0);

        return $day > $due ? (int) $due->diff($day)->days : 0;
    }

    public function isOverdueAt(\DateTimeImmutable $now): bool
    {
        return $this->isOpen() && $this->daysLateAt($now) > 0;
    }

    public function close(\DateTimeImmutable $returnedAt, Site $returnSite): void
    {
        $this->returnedAt = $returnedAt;
        $this->returnSite = $returnSite;
    }

    public function renew(\DateTimeImmutable $newDueAt): void
    {
        $this->dueAt = $newDueAt;
        ++$this->renewCount;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCopy(): Copy
    {
        return $this->copy;
    }

    public function getMember(): Member
    {
        return $this->member;
    }

    public function getLoanSite(): Site
    {
        return $this->loanSite;
    }

    public function getLoanedAt(): \DateTimeImmutable
    {
        return $this->loanedAt;
    }

    public function getDueAt(): \DateTimeImmutable
    {
        return $this->dueAt;
    }

    public function getReturnedAt(): ?\DateTimeImmutable
    {
        return $this->returnedAt;
    }

    public function getReturnSite(): ?Site
    {
        return $this->returnSite;
    }

    public function getRenewCount(): int
    {
        return $this->renewCount;
    }

    public function __toString(): string
    {
        return $this->copy->getBarcode().' → '.$this->member->getCardNumber();
    }
}
