<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PlanRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** Formule d'abonnement : fixe les quotas et la durée des prêts de l'adhérent. */
#[ORM\Entity(repositoryClass: PlanRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_plan_name', columns: ['name'])]
#[UniqueEntity('name')]
class Plan
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank]
    private string $name = '';

    /** Nombre maximal de prêts simultanés. */
    #[ORM\Column(type: 'smallint')]
    #[Assert\Positive]
    private int $maxLoans = 1;

    /** Durée d'un prêt (et d'une prolongation), en jours. */
    #[ORM\Column(type: 'smallint')]
    #[Assert\Positive]
    private int $loanDays = 14;

    #[ORM\Column(type: 'smallint')]
    #[Assert\PositiveOrZero]
    private int $maxRenewals = 0;

    #[ORM\Column(type: 'smallint')]
    #[Assert\PositiveOrZero]
    private int $maxReservations = 0;

    /** Prix annuel en centimes de dirham. */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $annualPriceCents = 0;

    /** Pénalité par jour de retard, en centimes (200 = 2 MAD, cf. DECISIONS R1). */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $dailyFineCents = 200;

    public static function create(
        string $name,
        int $maxLoans,
        int $loanDays,
        int $maxRenewals,
        int $maxReservations,
        int $annualPriceCents,
        int $dailyFineCents = 200,
    ): self {
        $plan = new self();
        $plan->name = $name;
        $plan->maxLoans = $maxLoans;
        $plan->loanDays = $loanDays;
        $plan->maxRenewals = $maxRenewals;
        $plan->maxReservations = $maxReservations;
        $plan->annualPriceCents = $annualPriceCents;
        $plan->dailyFineCents = $dailyFineCents;

        return $plan;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getMaxLoans(): int
    {
        return $this->maxLoans;
    }

    public function setMaxLoans(int $maxLoans): void
    {
        $this->maxLoans = $maxLoans;
    }

    public function getLoanDays(): int
    {
        return $this->loanDays;
    }

    public function setLoanDays(int $loanDays): void
    {
        $this->loanDays = $loanDays;
    }

    public function getMaxRenewals(): int
    {
        return $this->maxRenewals;
    }

    public function setMaxRenewals(int $maxRenewals): void
    {
        $this->maxRenewals = $maxRenewals;
    }

    public function getMaxReservations(): int
    {
        return $this->maxReservations;
    }

    public function setMaxReservations(int $maxReservations): void
    {
        $this->maxReservations = $maxReservations;
    }

    public function getAnnualPriceCents(): int
    {
        return $this->annualPriceCents;
    }

    public function setAnnualPriceCents(int $annualPriceCents): void
    {
        $this->annualPriceCents = $annualPriceCents;
    }

    public function getDailyFineCents(): int
    {
        return $this->dailyFineCents;
    }

    public function setDailyFineCents(int $dailyFineCents): void
    {
        $this->dailyFineCents = $dailyFineCents;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
