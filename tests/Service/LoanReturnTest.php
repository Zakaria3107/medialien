<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\CopyStatus;
use App\Enum\FineStatus;
use App\Enum\FineType;
use App\Enum\ReservationStatus;
use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use App\Exception\BusinessRuleException;
use App\Repository\TransferRepository;
use App\Service\Allocation;
use App\Tests\Support\ServiceTestCase;

/** Règles de retour (LoanService::returnCopy) : pénalité, premier réservant servi, transfert. */
final class LoanReturnTest extends ServiceTestCase
{
    public function testOnTimeReturnHasNoFineAndGoesBackOnTheShelf(): void
    {
        $member = $this->data->member('Salma');
        [, [$copy]] = $this->data->workWithCopies('Le Passé simple', [$this->data->talborjt]);
        $this->loans()->checkout($copy, $member, $this->data->talborjt);
        $this->travelDays(21); // dernier jour : pas en retard

        $result = $this->loans()->returnCopy($copy, $this->data->talborjt);

        self::assertNull($result->lateFine);
        self::assertSame(Allocation::SHELVE, $result->allocation->outcome);
        self::assertSame(CopyStatus::Available, $this->reload($copy)->getStatus());
        self::assertFalse($result->loan->isOpen());
    }

    public function testLateReturnCreatesAFineOfDaysLateTimesDailyRate(): void
    {
        $member = $this->data->member('Salma'); // Standard : 21 jours, 2 MAD/jour
        [, [$copy]] = $this->data->workWithCopies('Le Passé simple', [$this->data->talborjt]);
        $this->loans()->checkout($copy, $member, $this->data->talborjt);
        $this->travelDays(21 + 4);

        $result = $this->loans()->returnCopy($copy, $this->data->talborjt);

        self::assertNotNull($result->lateFine);
        self::assertSame(FineType::Late, $result->lateFine->getType());
        self::assertSame(4 * 200, $result->lateFine->getAmountCents()); // 8 MAD
        self::assertSame(FineStatus::Unpaid, $result->lateFine->getStatus());
    }

    public function testLateFineIsCappedAt30MadPerLoan(): void
    {
        $member = $this->data->member('Salma');
        [, [$copy]] = $this->data->workWithCopies('Le Passé simple', [$this->data->talborjt]);
        $this->loans()->checkout($copy, $member, $this->data->talborjt);
        $this->travelDays(21 + 40); // 40 jours × 2 MAD = 80 MAD → plafonné

        $result = $this->loans()->returnCopy($copy, $this->data->talborjt);

        self::assertSame(3000, $result->lateFine?->getAmountCents());
    }

    public function testFirstReserverIsServedNotTheSecond(): void
    {
        [$work, [$copy]] = $this->data->workWithCopies('Chanson douce', [$this->data->talborjt]);
        $this->data->openLoan($copy, $this->data->member('Brahim'), $this->now()->modify('-3 days'));
        $first = $this->data->waitingReservation($work, $this->data->member('Aya'), $this->data->talborjt, $this->now()->modify('-2 days'));
        $second = $this->data->waitingReservation($work, $this->data->member('Lina'), $this->data->talborjt, $this->now()->modify('-1 day'));

        $result = $this->loans()->returnCopy($copy, $this->data->talborjt);

        self::assertSame(Allocation::HOLD_FOR_RESERVATION, $result->allocation->outcome);
        self::assertSame($first, $result->allocation->reservation);
        self::assertSame(ReservationStatus::Ready, $this->reload($first)->getStatus());
        self::assertSame($copy, $first->getAssignedCopy());
        self::assertEquals($this->now()->modify('+5 days'), $first->getHoldUntil());
        self::assertSame(CopyStatus::OnHold, $this->reload($copy)->getStatus());
        self::assertSame(ReservationStatus::Waiting, $this->reload($second)->getStatus());
        self::assertNull($second->getAssignedCopy());
    }

    public function testReturnAtTheOtherSiteSendsTheCopyBackHome(): void
    {
        $member = $this->data->member('Rim');
        [, [$copy]] = $this->data->workWithCopies('Désert', [$this->data->talborjt]);
        $this->loans()->checkout($copy, $member, $this->data->talborjt);

        $result = $this->loans()->returnCopy($copy, $this->data->hay);

        self::assertSame(Allocation::SEND_HOME, $result->allocation->outcome);
        $transfer = $result->allocation->transfer;
        self::assertNotNull($transfer);
        self::assertSame(TransferReason::ReturnToHome, $transfer->getReason());
        self::assertSame($this->data->hay, $transfer->getFromSite());
        self::assertSame($this->data->talborjt, $transfer->getToSite());
        self::assertSame(CopyStatus::InTransit, $this->reload($copy)->getStatus());
        self::assertSame($this->data->hay, $copy->getCurrentSite());

        // Réception à Talborjt : l'exemplaire est de nouveau disponible chez lui.
        $this->travelDays(1);
        $this->transfers()->receive($transfer, $this->data->talborjt);
        self::assertSame(TransferStatus::Received, $this->reload($transfer)->getStatus());
        self::assertSame(CopyStatus::Available, $this->reload($copy)->getStatus());
        self::assertSame($this->data->talborjt, $copy->getCurrentSite());
    }

    public function testTransferCannotBeReceivedAtTheWrongSiteNorTwice(): void
    {
        $member = $this->data->member('Rim');
        [, [$copy]] = $this->data->workWithCopies('Désert', [$this->data->talborjt]);
        $this->loans()->checkout($copy, $member, $this->data->talborjt);
        $transfer = $this->loans()->returnCopy($copy, $this->data->hay)->allocation->transfer;
        self::assertNotNull($transfer);

        try {
            $this->transfers()->receive($transfer, $this->data->hay);
            self::fail('Réception sur le mauvais site acceptée.');
        } catch (BusinessRuleException $e) {
            self::assertSame('Ce transfert est destiné à Talborjt.', $e->getMessage());
        }

        $this->transfers()->receive($transfer, $this->data->talborjt);
        $this->expectExceptionMessage('Ce transfert a déjà été réceptionné.');
        $this->transfers()->receive($transfer, $this->data->talborjt);
    }

    public function testReturningACopyWithoutOpenLoanIsRefused(): void
    {
        [, [$copy]] = $this->data->workWithCopies('Désert', [$this->data->talborjt]);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Aucun prêt en cours');
        $this->loans()->returnCopy($copy, $this->data->talborjt);
    }

    public function testNoDuplicateTransferIsCreatedOnReturn(): void
    {
        $member = $this->data->member('Rim');
        [, [$copy]] = $this->data->workWithCopies('Désert', [$this->data->talborjt]);
        $this->loans()->checkout($copy, $member, $this->data->talborjt);
        $this->loans()->returnCopy($copy, $this->data->hay);

        $transfers = self::getContainer()->get(TransferRepository::class)->findBy(['copy' => $copy]);
        self::assertCount(1, $transfers);
    }
}
