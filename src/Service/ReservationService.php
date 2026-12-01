<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\Transfer;
use App\Entity\Work;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferReason;
use App\Exception\BusinessRuleException;
use App\Repository\CopyRepository;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Réservations et file d'attente.
 * Règle centrale : la file d'une œuvre est COMMUNE aux deux sites et suit l'ordre d'arrivée ;
 * tout exemplaire qui se libère va au premier de la file, quitte à être transféré.
 */
final class ReservationService
{
    use TransactionalTrait;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ReservationRepository $reservations,
        private readonly CopyRepository $copies,
        private readonly LoanRepository $loans,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Réserve une œuvre, à retirer sur $pickupSite.
     * Refusée si un exemplaire est disponible sur le site de retrait (il suffit de l'emprunter).
     * Si un exemplaire n'est disponible que sur l'autre site, la réservation est servie par transfert,
     * dans l'ordre de la file (DECISIONS Q2).
     */
    public function reserve(Work $work, Member $member, Site $pickupSite): Reservation
    {
        return $this->transactional(function () use ($work, $member, $pickupSite): Reservation {
            $now = $this->clock->now();

            if (!$member->isSubscriptionActiveAt($now)) {
                throw new BusinessRuleException(sprintf('Abonnement expiré depuis le %s : réservation impossible.', $member->getSubscriptionEnd()->format('d/m/Y')));
            }
            if ($this->reservations->hasActive($member, $work)) {
                throw new BusinessRuleException('Vous avez déjà une réservation en cours pour ce document.');
            }
            $maxReservations = $member->getPlan()->getMaxReservations();
            if ($this->reservations->countActive($member) >= $maxReservations) {
                throw new BusinessRuleException(sprintf('Limite atteinte : %d réservation(s) simultanée(s) avec la formule %s.', $maxReservations, $member->getPlan()->getName()));
            }
            foreach ($this->loans->findOpenLoans($member) as $loan) {
                if ($loan->getCopy()->getWork() === $work) {
                    throw new BusinessRuleException('Vous avez déjà ce document en prêt.');
                }
            }
            if (null !== $this->copies->findOneAvailable($work, $pickupSite)) {
                throw new BusinessRuleException(sprintf('Ce document est disponible en rayon à %s : vous pouvez l\'emprunter directement.', $pickupSite->getName()));
            }

            $reservation = Reservation::create($work, $member, $pickupSite, $now);
            $this->em->persist($reservation);
            $this->em->flush();

            $this->serveQueue($work);

            return $reservation;
        });
    }

    /** L'adhérent (ou un bibliothécaire) annule. Un exemplaire déjà mis de côté passe au suivant. */
    public function cancel(Reservation $reservation): void
    {
        $this->transactional(function () use ($reservation): void {
            if (!$reservation->isActive()) {
                throw new BusinessRuleException('Cette réservation n\'est plus active.');
            }
            $wasReady = ReservationStatus::Ready === $reservation->getStatus();
            $reservation->close(ReservationStatus::Cancelled, $this->clock->now());

            $copy = $reservation->getAssignedCopy();
            if ($wasReady && null !== $copy) {
                $this->em->flush();
                $this->allocateFreedCopy($copy, $copy->getCurrentSite());
            }
            // Si l'exemplaire était en route, il sera réattribué à sa réception (TransferService).
        });
    }

    /**
     * Réservations « prêtes » non retirées à temps → expirées ; l'exemplaire passe au suivant.
     * Appelée par la commande app:reservations:expire.
     *
     * @return list<Reservation> les réservations expirées
     */
    public function expireOverdue(): array
    {
        return $this->transactional(function (): array {
            $now = $this->clock->now();
            $expired = $this->reservations->findReadyExpiredAt($now);
            foreach ($expired as $reservation) {
                $reservation->close(ReservationStatus::Expired, $now);
                $this->em->flush();
                $copy = $reservation->getAssignedCopy();
                if (null !== $copy) {
                    $this->allocateFreedCopy($copy, $copy->getCurrentSite());
                }
            }

            return $expired;
        });
    }

    /**
     * Un exemplaire vient de se libérer sur $site (retour, réception d'un transfert, expiration…).
     * 1. Quelqu'un attend l'œuvre → le PREMIER de la file l'obtient : mis de côté s'il retire ici,
     *    sinon transféré vers son site de retrait.
     * 2. Sinon, s'il n'est pas chez lui → renvoyé à son site d'origine.
     * 3. Sinon → disponible en rayon.
     * À appeler dans une transaction.
     */
    public function allocateFreedCopy(Copy $copy, Site $site): Allocation
    {
        $now = $this->clock->now();
        $copy->setCurrentSite($site);

        $first = $this->reservations->findFirstInQueue($copy->getWork());
        if (null !== $first) {
            $allocation = $this->assignToReservation($copy, $first, $now);
        } elseif ($site !== $copy->getHomeSite()) {
            $copy->setStatus(CopyStatus::InTransit);
            $transfer = Transfer::create($copy, $site, $copy->getHomeSite(), TransferReason::ReturnToHome, $now);
            $this->em->persist($transfer);
            $allocation = Allocation::sendHome($transfer);
        } else {
            $copy->setStatus(CopyStatus::Available);
            $allocation = Allocation::shelve();
        }
        $this->em->flush();

        return $allocation;
    }

    /** Sert la file avec les exemplaires disponibles, du premier au dernier réservant. */
    private function serveQueue(Work $work): void
    {
        $now = $this->clock->now();
        foreach ($this->reservations->findQueue($work) as $reservation) {
            // De préférence un exemplaire déjà sur le site de retrait, sinon n'importe où (→ transfert).
            $copy = $this->copies->findOneAvailable($work, $reservation->getPickupSite())
                ?? $this->copies->findOneAvailable($work);
            if (null === $copy) {
                return;
            }
            $this->assignToReservation($copy, $reservation, $now);
            $this->em->flush();
        }
    }

    private function assignToReservation(Copy $copy, Reservation $reservation, \DateTimeImmutable $now): Allocation
    {
        if ($copy->getCurrentSite() === $reservation->getPickupSite()) {
            $copy->setStatus(CopyStatus::OnHold);
            $reservation->markReady($copy, $now);

            return Allocation::holdFor($reservation);
        }

        $copy->setStatus(CopyStatus::InTransit);
        $reservation->assignCopy($copy);
        $transfer = Transfer::create($copy, $copy->getCurrentSite(), $reservation->getPickupSite(), TransferReason::Reservation, $now, $reservation);
        $this->em->persist($transfer);

        return Allocation::sendFor($reservation, $transfer);
    }
}
