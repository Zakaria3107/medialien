<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Fine;
use App\Entity\Loan;
use App\Entity\Member;
use App\Enum\DamageLevel;
use App\Enum\FineType;
use App\Repository\FineRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Calcule et crée les pénalités (retard, perte, dégradation) et dit si un adhérent est bloqué.
 * Tous les montants sont en centimes de dirham.
 */
final class FineService
{
    /** Plafond de la pénalité de retard pour un prêt : 30 MAD (DECISIONS R1). */
    public const LATE_FINE_CAP_CENTS = 3000;
    /** Au-delà de 50 MAD d'impayés, l'adhérent ne peut plus emprunter ni prolonger. */
    public const BLOCKING_THRESHOLD_CENTS = 5000;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly FineRepository $fines,
    ) {
    }

    /** jours de retard × amende/jour de la formule, plafonné à 30 MAD. */
    public function lateFineCents(Loan $loan, \DateTimeImmutable $returnedAt): int
    {
        $daysLate = $loan->daysLateAt($returnedAt);

        return min($daysLate * $loan->getMember()->getPlan()->getDailyFineCents(), self::LATE_FINE_CAP_CENTS);
    }

    public function createLateFineIfAny(Loan $loan, \DateTimeImmutable $returnedAt): ?Fine
    {
        $amount = $this->lateFineCents($loan, $returnedAt);
        if (0 === $amount) {
            return null;
        }

        return $this->create($loan, FineType::Late, $amount, $returnedAt);
    }

    /** Perte : on facture le prix de remplacement de l'édition. */
    public function createLostFine(Loan $loan, \DateTimeImmutable $now): ?Fine
    {
        $price = $loan->getCopy()->getEdition()->getReplacementPriceCents();

        return $price > 0 ? $this->create($loan, FineType::Lost, $price, $now) : null;
    }

    /** Dégradation : forfait de 20 MAD (légère) ou 50 MAD (grave). */
    public function createDamageFine(Loan $loan, DamageLevel $level, \DateTimeImmutable $now): Fine
    {
        return $this->create($loan, FineType::Damaged, $level->amountCents(), $now);
    }

    public function unpaidTotalCents(Member $member): int
    {
        return $this->fines->sumUnpaidCents($member);
    }

    public function isBlocked(Member $member): bool
    {
        return $this->unpaidTotalCents($member) > self::BLOCKING_THRESHOLD_CENTS;
    }

    private function create(Loan $loan, FineType $type, int $amountCents, \DateTimeImmutable $now): Fine
    {
        $fine = Fine::create($loan->getMember(), $loan, $type, $amountCents, $now);
        $this->em->persist($fine);

        return $fine;
    }
}
