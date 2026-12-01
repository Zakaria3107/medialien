<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Fine;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Site;
use App\Enum\CopyStatus;
use App\Enum\DamageLevel;
use App\Enum\ReservationStatus;
use App\Exception\BusinessRuleException;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Prêts au guichet : emprunt, retour, prolongation, perte et dégradation.
 * Chaque opération est une transaction ; l'exemplaire est verrouillé (SELECT … FOR UPDATE)
 * pour que deux bibliothécaires ne puissent pas prêter le même exemplaire au même moment.
 */
final class LoanService
{
    use TransactionalTrait;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LoanRepository $loans,
        private readonly ReservationRepository $reservations,
        private readonly FineService $fineService,
        private readonly ReservationService $reservationService,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Prête un exemplaire à un adhérent, au guichet de $site.
     *
     * @param int $simulatedProcessingMs pause volontaire APRÈS les vérifications, uniquement pour
     *                                   démontrer le verrou dans le test de concurrence
     */
    public function checkout(Copy $copy, Member $member, Site $site, int $simulatedProcessingMs = 0): Loan
    {
        return $this->transactional(function () use ($copy, $member, $site, $simulatedProcessingMs): Loan {
            // Verrou exclusif sur la ligne de l'exemplaire + relecture de son état réel en base.
            $this->em->refresh($copy, LockMode::PESSIMISTIC_WRITE);
            $now = $this->clock->now();

            $this->assertMemberCanBorrow($member, $now);

            $reservation = null;
            if (CopyStatus::OnHold === $copy->getStatus()) {
                $reservation = $this->reservations->findReadyForCopy($copy);
                if (null === $reservation || $reservation->getMember() !== $member) {
                    throw new BusinessRuleException('Exemplaire mis de côté pour un autre adhérent.');
                }
            } elseif (CopyStatus::Available !== $copy->getStatus()) {
                throw new BusinessRuleException(sprintf('Exemplaire non disponible (statut : %s).', $copy->getStatus()->label()));
            }
            if ($copy->getCurrentSite() !== $site) {
                throw new BusinessRuleException(sprintf('Cet exemplaire se trouve à %s, pas à %s.', $copy->getCurrentSite()->getName(), $site->getName()));
            }

            if ($simulatedProcessingMs > 0) {
                usleep($simulatedProcessingMs * 1000);
            }

            $loanDays = $member->getPlan()->getLoanDays();
            $loan = Loan::create($copy, $member, $site, $now, $now->modify("+{$loanDays} days"));
            $copy->setStatus(CopyStatus::OnLoan);
            $reservation?->close(ReservationStatus::Fulfilled, $now);
            $this->em->persist($loan);

            return $loan;
        });
    }

    /**
     * Retour d'un exemplaire sur $site : clôt le prêt, calcule l'éventuelle pénalité de retard,
     * puis décide où va l'exemplaire (premier réservant, retour à son site, ou rayon).
     */
    public function returnCopy(Copy $copy, Site $site): ReturnResult
    {
        return $this->transactional(function () use ($copy, $site): ReturnResult {
            $this->em->refresh($copy, LockMode::PESSIMISTIC_WRITE);
            $loan = $this->loans->findOpenLoanForCopy($copy)
                ?? throw new BusinessRuleException(sprintf('Aucun prêt en cours pour l\'exemplaire %s.', $copy->getBarcode()));

            $now = $this->clock->now();
            $loan->close($now, $site);
            $fine = $this->fineService->createLateFineIfAny($loan, $now);
            $this->em->flush();

            $allocation = $this->reservationService->allocateFreedCopy($copy, $site);

            return new ReturnResult($loan, $fine, $allocation);
        });
    }

    /** Prolonge un prêt : nouvelle échéance = aujourd'hui + durée de prêt de la formule. */
    public function renew(Loan $loan): Loan
    {
        return $this->transactional(function () use ($loan): Loan {
            $refusal = $this->renewalRefusal($loan);
            if (null !== $refusal) {
                throw new BusinessRuleException($refusal);
            }
            $loan->renew($this->clock->now()->modify('+'.$loan->getMember()->getPlan()->getLoanDays().' days'));

            return $loan;
        });
    }

    /**
     * Pourquoi ce prêt ne peut-il pas être prolongé ? Null = il peut l'être.
     * Utilisé par renew() ET par l'espace adhérent pour n'afficher le bouton que s'il est utile.
     */
    public function renewalRefusal(Loan $loan): ?string
    {
        $member = $loan->getMember();
        $plan = $member->getPlan();

        return match (true) {
            !$loan->isOpen() => 'Ce prêt est déjà terminé.',
            $loan->isOverdueAt($this->clock->now()) => 'Prêt en retard : prolongation impossible, merci de rapporter le document.',
            $loan->getRenewCount() >= $plan->getMaxRenewals() => sprintf('Nombre maximal de prolongations atteint (%d avec la formule %s).', $plan->getMaxRenewals(), $plan->getName()),
            $this->reservations->hasWaiting($loan->getCopy()->getWork()) => 'Un autre adhérent attend ce document : prolongation impossible.',
            $this->fineService->isBlocked($member) => $this->blockedMessage($member),
            default => null,
        };
    }

    /** Exemplaire perdu : prêt clos, exemplaire retiré du stock, prix de remplacement facturé. */
    public function declareLost(Loan $loan): ?Fine
    {
        return $this->transactional(function () use ($loan): ?Fine {
            $copy = $loan->getCopy();
            $this->em->refresh($copy, LockMode::PESSIMISTIC_WRITE);
            if (!$loan->isOpen()) {
                throw new BusinessRuleException('Ce prêt est déjà terminé.');
            }
            $now = $this->clock->now();
            $loan->close($now, $copy->getCurrentSite());
            $copy->setStatus(CopyStatus::Lost);

            return $this->fineService->createLostFine($loan, $now);
        });
    }

    /**
     * Exemplaire rendu abîmé sur $site : prêt clos, éventuel retard facturé, forfait de dégradation,
     * exemplaire retiré du stock prêtable.
     *
     * @return list<Fine>
     */
    public function returnDamaged(Copy $copy, Site $site, DamageLevel $level): array
    {
        return $this->transactional(function () use ($copy, $site, $level): array {
            $this->em->refresh($copy, LockMode::PESSIMISTIC_WRITE);
            $loan = $this->loans->findOpenLoanForCopy($copy)
                ?? throw new BusinessRuleException(sprintf('Aucun prêt en cours pour l\'exemplaire %s.', $copy->getBarcode()));

            $now = $this->clock->now();
            $loan->close($now, $site);
            $copy->setCurrentSite($site);
            $copy->setStatus(CopyStatus::Damaged);

            return array_values(array_filter([
                $this->fineService->createLateFineIfAny($loan, $now),
                $this->fineService->createDamageFine($loan, $level, $now),
            ]));
        });
    }

    private function assertMemberCanBorrow(Member $member, \DateTimeImmutable $now): void
    {
        if (!$member->isSubscriptionActiveAt($now)) {
            throw new BusinessRuleException(sprintf('Abonnement expiré depuis le %s.', $member->getSubscriptionEnd()->format('d/m/Y')));
        }
        $plan = $member->getPlan();
        if ($this->loans->countOpenLoans($member) >= $plan->getMaxLoans()) {
            throw new BusinessRuleException(sprintf('Quota atteint : %d prêts simultanés au maximum avec la formule %s.', $plan->getMaxLoans(), $plan->getName()));
        }
        if ($this->fineService->isBlocked($member)) {
            throw new BusinessRuleException($this->blockedMessage($member));
        }
    }

    private function blockedMessage(Member $member): string
    {
        return sprintf('Pénalités impayées : %s MAD (au-delà de %d MAD, emprunts et prolongations sont bloqués).',
            number_format($this->fineService->unpaidTotalCents($member) / 100, 2, ',', ' '),
            FineService::BLOCKING_THRESHOLD_CENTS / 100);
    }
}
