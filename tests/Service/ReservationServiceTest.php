<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use App\Exception\BusinessRuleException;
use App\Repository\ReservationRepository;
use App\Repository\TransferRepository;
use App\Service\Allocation;
use App\Tests\Support\ServiceTestCase;

/**
 * Réservations et file d'attente (ReservationService).
 * Les trois tests « inter-sites » sont ceux demandés par Zakaria (CLAUDE.md, DECISIONS Q2).
 */
final class ReservationServiceTest extends ServiceTestCase
{
    // ---------------------------------------------------------------- refus

    public function testRefusedWhenACopyIsAvailableAtThePickupSite(): void
    {
        [$work] = $this->data->workWithCopies('Le Petit Prince', [$this->data->talborjt]);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Ce document est disponible en rayon à Talborjt');
        $this->reservations()->reserve($work, $this->data->member('Adam'), $this->data->talborjt);
    }

    public function testRefusedBeyondThePlanReservationLimit(): void
    {
        $member = $this->data->member('Adam', $this->data->decouverte); // 2 réservations max
        foreach (['A', 'B', 'C'] as $i => $title) {
            [$work, [$copy]] = $this->data->workWithCopies($title, [$this->data->talborjt]);
            $this->data->openLoan($copy, $this->data->member('Emprunteur'.$i), $this->now()->modify('-1 day'));
            if ($i < 2) {
                $this->reservations()->reserve($work, $member, $this->data->talborjt);
            }
        }

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Limite atteinte : 2 réservation(s) simultanée(s) avec la formule Découverte');
        $this->reservations()->reserve($work, $member, $this->data->talborjt);
    }

    public function testRefusedWhenMemberAlreadyHasAnActiveReservationForTheWork(): void
    {
        $member = $this->data->member('Adam');
        [$work, [$copy]] = $this->data->workWithCopies('Le Petit Prince', [$this->data->talborjt]);
        $this->data->openLoan($copy, $this->data->member('Nadia'), $this->now()->modify('-1 day'));
        $this->reservations()->reserve($work, $member, $this->data->talborjt);

        $this->expectExceptionMessage('Vous avez déjà une réservation en cours pour ce document.');
        $this->reservations()->reserve($work, $member, $this->data->hay);
    }

    // ---------------------------------------------------------------- inter-sites (tests imposés)

    /**
     * Test imposé n°1 — exemplaire disponible seulement sur l'autre site :
     * réservation acceptée + transfert créé + file respectée.
     * A puis B réservent pour Talborjt ; l'unique exemplaire est à Hay Mohammadi.
     * Il part pour A (premier) ; B reste en file, 2e, sans exemplaire.
     */
    public function testCopyOnlyAvailableAtOtherSiteIsTransferredAndQueueIsRespected(): void
    {
        [$work, [$copy]] = $this->data->workWithCopies('Le Pays des autres', [$this->data->hay]);
        $memberA = $this->data->member('Achraf');
        $memberB = $this->data->member('Houda');

        $reservationA = $this->reservations()->reserve($work, $memberA, $this->data->talborjt);
        $this->clock->modify('+1 hour');
        $reservationB = $this->reservations()->reserve($work, $memberB, $this->data->talborjt);

        // Réservation acceptée et exemplaire affecté à A, en route vers Talborjt.
        self::assertSame(ReservationStatus::Waiting, $this->reload($reservationA)->getStatus());
        self::assertSame($copy, $reservationA->getAssignedCopy());
        self::assertSame(CopyStatus::InTransit, $this->reload($copy)->getStatus());
        $transfers = self::getContainer()->get(TransferRepository::class)->findBy(['copy' => $copy]);
        self::assertCount(1, $transfers);
        self::assertSame(TransferReason::Reservation, $transfers[0]->getReason());
        self::assertSame($this->data->hay, $transfers[0]->getFromSite());
        self::assertSame($this->data->talborjt, $transfers[0]->getToSite());
        self::assertSame($reservationA, $transfers[0]->getReservation());

        // File respectée : B est 2e, en attente, sans exemplaire.
        $queue = self::getContainer()->get(ReservationRepository::class);
        self::assertSame(1, $queue->positionInQueue($reservationA));
        self::assertSame(2, $queue->positionInQueue($this->reload($reservationB)));
        self::assertNull($reservationB->getAssignedCopy());
    }

    /**
     * Test imposé n°2 — transfert sans file d'attente.
     * B choisit Talborjt ; le seul exemplaire disponible est à Hay Mohammadi.
     * Réservation acceptée, exemplaire affecté à B, transfert vers Talborjt ;
     * à la réception, la réservation est prête (mise de côté 5 jours).
     */
    public function testTransferWithoutQueue(): void
    {
        [$work, [$copy]] = $this->data->workWithCopies('La Nuit sacrée', [$this->data->hay]);
        $memberB = $this->data->member('Ilyas', homeSite: $this->data->talborjt);

        $reservation = $this->reservations()->reserve($work, $memberB, $this->data->talborjt);

        self::assertSame(ReservationStatus::Waiting, $this->reload($reservation)->getStatus());
        self::assertSame($copy, $reservation->getAssignedCopy());
        self::assertSame(CopyStatus::InTransit, $this->reload($copy)->getStatus());
        $transfer = self::getContainer()->get(TransferRepository::class)->findOneBy(['reservation' => $reservation]);
        self::assertNotNull($transfer);
        self::assertSame($this->data->talborjt, $transfer->getToSite());
        self::assertSame(TransferStatus::InTransit, $transfer->getStatus());

        // Réception à Talborjt le lendemain → mise de côté pour B.
        $this->travelDays(1);
        $allocation = $this->transfers()->receive($transfer, $this->data->talborjt);
        self::assertSame(Allocation::HOLD_FOR_RESERVATION, $allocation->outcome);
        self::assertSame(ReservationStatus::Ready, $this->reload($reservation)->getStatus());
        self::assertSame(CopyStatus::OnHold, $this->reload($copy)->getStatus());
        self::assertSame($this->data->talborjt, $copy->getCurrentSite());
        self::assertEquals($this->now()->modify('+5 days'), $reservation->getHoldUntil());
    }

    /**
     * Test imposé n°3 — priorité entre deux sites.
     * Tous les exemplaires sont empruntés. A réserve (retrait Talborjt), puis B (retrait Hay Mohammadi).
     * Un exemplaire est rendu à Hay Mohammadi : il va à A (premier), transfert vers Talborjt,
     * et B reste en attente sans exemplaire — même si le livre est revenu « de son côté ».
     */
    public function testPriorityBetweenTwoSitesFollowsReservationOrder(): void
    {
        [$work, [$copy1, $copy2]] = $this->data->workWithCopies('L\'Alchimiste', [$this->data->talborjt, $this->data->hay]);
        $this->data->openLoan($copy1, $this->data->member('Othmane'), $this->now()->modify('-5 days'));
        $this->data->openLoan($copy2, $this->data->member('Malika', homeSite: $this->data->hay), $this->now()->modify('-4 days'));

        $memberA = $this->data->member('Meryem', homeSite: $this->data->talborjt);
        $memberB = $this->data->member('Soufiane', homeSite: $this->data->hay);
        $reservationA = $this->reservations()->reserve($work, $memberA, $this->data->talborjt);
        $this->clock->modify('+2 hours');
        $reservationB = $this->reservations()->reserve($work, $memberB, $this->data->hay);

        $this->travelDays(1);
        $result = $this->loans()->returnCopy($copy2, $this->data->hay);

        self::assertSame(Allocation::SEND_FOR_RESERVATION, $result->allocation->outcome);
        self::assertSame($reservationA, $result->allocation->reservation);
        self::assertSame($copy2, $this->reload($reservationA)->getAssignedCopy());
        self::assertSame($this->data->talborjt, $result->allocation->transfer?->getToSite());
        self::assertSame(CopyStatus::InTransit, $this->reload($copy2)->getStatus());

        self::assertSame(ReservationStatus::Waiting, $this->reload($reservationB)->getStatus());
        self::assertNull($reservationB->getAssignedCopy());
    }

    // ---------------------------------------------------------------- file FIFO, expiration, annulation

    public function testQueueIsServedInReservationOrder(): void
    {
        [$work, [$copy]] = $this->data->workWithCopies('Texaco', [$this->data->talborjt]);
        $this->data->openLoan($copy, $this->data->member('Rachid'), $this->now()->modify('-2 days'));
        $members = [$this->data->member('Un'), $this->data->member('Deux'), $this->data->member('Trois')];
        $reservations = [];
        foreach ($members as $member) {
            $reservations[] = $this->reservations()->reserve($work, $member, $this->data->talborjt);
            $this->clock->modify('+1 minute');
        }

        $served = [];
        foreach ($members as $i => $member) {
            $result = $this->loans()->returnCopy($copy, $this->data->talborjt);
            $served[] = $result->allocation->reservation?->getMember()->getUser()->getFirstName();
            $this->loans()->checkout($copy, $member, $this->data->talborjt); // il vient le chercher…
            $this->clock->modify('+1 day');
        }

        self::assertSame(['Un', 'Deux', 'Trois'], $served);
    }

    public function testUncollectedReadyReservationExpiresAndCopyGoesToTheNextInQueue(): void
    {
        [$work, [$copy]] = $this->data->workWithCopies('Kiffe kiffe demain', [$this->data->talborjt]);
        $this->data->openLoan($copy, $this->data->member('Rachid'), $this->now()->modify('-2 days'));
        $first = $this->reservations()->reserve($work, $this->data->member('Premier'), $this->data->talborjt);
        $this->clock->modify('+1 hour');
        $second = $this->reservations()->reserve($work, $this->data->member('Second'), $this->data->talborjt);
        $this->loans()->returnCopy($copy, $this->data->talborjt); // prêt pour Premier, jusqu'à J+5

        $this->travelDays(5);
        self::assertSame([], $this->reservations()->expireOverdue(), 'Encore dans le délai de 5 jours.');

        $this->clock->modify('+1 day');
        $expired = $this->reservations()->expireOverdue();

        self::assertSame([$first], $expired);
        self::assertSame(ReservationStatus::Expired, $this->reload($first)->getStatus());
        self::assertSame(ReservationStatus::Ready, $this->reload($second)->getStatus());
        self::assertSame($copy, $second->getAssignedCopy());
        self::assertSame(CopyStatus::OnHold, $this->reload($copy)->getStatus());
    }

    public function testExpiredReservationWithoutQueueFreesTheCopy(): void
    {
        [$work, [$copy]] = $this->data->workWithCopies('Kiffe kiffe demain', [$this->data->talborjt]);
        $this->data->openLoan($copy, $this->data->member('Rachid'), $this->now()->modify('-2 days'));
        $this->reservations()->reserve($work, $this->data->member('Seul'), $this->data->talborjt);
        $this->loans()->returnCopy($copy, $this->data->talborjt);

        $this->travelDays(6);
        $this->reservations()->expireOverdue();

        self::assertSame(CopyStatus::Available, $this->reload($copy)->getStatus());
    }

    public function testCancellingAReadyReservationPassesTheCopyToTheNext(): void
    {
        [$work, [$copy]] = $this->data->workWithCopies('Matilda', [$this->data->talborjt]);
        $this->data->openLoan($copy, $this->data->member('Rachid'), $this->now()->modify('-2 days'));
        $first = $this->reservations()->reserve($work, $this->data->member('Premier'), $this->data->talborjt);
        $this->clock->modify('+1 hour');
        $second = $this->reservations()->reserve($work, $this->data->member('Second'), $this->data->talborjt);
        $this->loans()->returnCopy($copy, $this->data->talborjt);

        $this->reservations()->cancel($first);

        self::assertSame(ReservationStatus::Cancelled, $this->reload($first)->getStatus());
        self::assertSame(ReservationStatus::Ready, $this->reload($second)->getStatus());
        self::assertSame($copy, $second->getAssignedCopy());
    }
}
