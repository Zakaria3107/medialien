<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Exception\BusinessRuleException;
use App\Tests\Support\ServiceTestCase;

/** Règles d'emprunt (LoanService::checkout). */
final class LoanCheckoutTest extends ServiceTestCase
{
    public function testDueDateFollowsThePlanLoanDays(): void
    {
        $standard = $this->data->member('Amine', $this->data->standard);
        $famille = $this->data->member('Kenza', $this->data->famille);
        [, [$c1, $c2]] = $this->data->workWithCopies('La Boîte à merveilles', [$this->data->talborjt, $this->data->talborjt]);

        $loan21 = $this->loans()->checkout($c1, $standard, $this->data->talborjt);
        $loan28 = $this->loans()->checkout($c2, $famille, $this->data->talborjt);

        self::assertEquals($this->now()->modify('+21 days'), $loan21->getDueAt());
        self::assertEquals($this->now()->modify('+28 days'), $loan28->getDueAt());
        self::assertSame(CopyStatus::OnLoan, $this->reload($c1)->getStatus());
    }

    public function testRefusedWhenPlanQuotaIsReached(): void
    {
        $member = $this->data->member('Omar', $this->data->decouverte); // 3 prêts max
        [, $copies] = $this->data->workWithCopies('Germinal', array_fill(0, 4, $this->data->talborjt));

        for ($i = 0; $i < 3; ++$i) {
            $this->loans()->checkout($copies[$i], $member, $this->data->talborjt);
        }

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Quota atteint : 3 prêts simultanés');
        $this->loans()->checkout($copies[3], $member, $this->data->talborjt);
    }

    public function testRefusedWhenSubscriptionHasExpired(): void
    {
        $member = $this->data->member('Hajar', end: $this->now()->modify('-1 day'));
        [, [$copy]] = $this->data->workWithCopies('Candide', [$this->data->talborjt]);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Abonnement expiré');
        $this->loans()->checkout($copy, $member, $this->data->talborjt);
    }

    public function testSubscriptionIsStillValidOnItsLastDay(): void
    {
        $member = $this->data->member('Hajar', end: $this->now()->setTime(0, 0));
        [, [$copy]] = $this->data->workWithCopies('Candide', [$this->data->talborjt]);

        $loan = $this->loans()->checkout($copy, $member, $this->data->talborjt);

        self::assertTrue($loan->isOpen());
    }

    public function testRefusedWhenUnpaidFinesExceed50Mad(): void
    {
        $member = $this->data->member('Yassine');
        $this->data->unpaidFine($member, 3000);
        $this->data->unpaidFine($member, 2001); // 50,01 MAD au total
        [, [$copy]] = $this->data->workWithCopies('Nedjma', [$this->data->talborjt]);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Pénalités impayées : 50,01 MAD');
        $this->loans()->checkout($copy, $member, $this->data->talborjt);
    }

    public function testExactly50MadOfUnpaidFinesDoesNotBlock(): void
    {
        $member = $this->data->member('Yassine');
        $this->data->unpaidFine($member, 5000); // « > 50 MAD » bloque, 50 MAD pile non
        [, [$copy]] = $this->data->workWithCopies('Nedjma', [$this->data->talborjt]);

        self::assertTrue($this->loans()->checkout($copy, $member, $this->data->talborjt)->isOpen());
    }

    public function testRefusedWhenCopyIsAlreadyOnLoan(): void
    {
        $first = $this->data->member('Salma');
        $second = $this->data->member('Reda');
        [, [$copy]] = $this->data->workWithCopies('L\'Étranger', [$this->data->talborjt]);
        $this->loans()->checkout($copy, $first, $this->data->talborjt);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Exemplaire non disponible (statut : Emprunté)');
        $this->loans()->checkout($copy, $second, $this->data->talborjt);
    }

    public function testRefusedWhenCopyIsAtTheOtherSite(): void
    {
        $member = $this->data->member('Salma');
        [, [$copy]] = $this->data->workWithCopies('L\'Étranger', [$this->data->hay]);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Cet exemplaire se trouve à Hay Mohammadi');
        $this->loans()->checkout($copy, $member, $this->data->talborjt);
    }

    public function testCopyOnHoldCanOnlyBeBorrowedByTheMemberItIsHeldFor(): void
    {
        $holder = $this->data->member('Ghita');
        $other = $this->data->member('Mehdi');
        [$work, [$copy]] = $this->data->workWithCopies('Partir', [$this->data->talborjt]);
        $this->data->openLoan($copy, $this->data->member('Anas'), $this->now()->modify('-5 days'));
        $reservation = $this->reservations()->reserve($work, $holder, $this->data->talborjt);
        $this->loans()->returnCopy($copy, $this->data->talborjt); // → mis de côté pour Ghita

        try {
            $this->loans()->checkout($copy, $other, $this->data->talborjt);
            self::fail('Un autre adhérent ne doit pas pouvoir emprunter un exemplaire mis de côté.');
        } catch (BusinessRuleException $e) {
            self::assertSame('Exemplaire mis de côté pour un autre adhérent.', $e->getMessage());
        }

        $loan = $this->loans()->checkout($copy, $holder, $this->data->talborjt);
        self::assertSame($holder, $loan->getMember());
        self::assertSame(ReservationStatus::Fulfilled, $this->reload($reservation)->getStatus());
    }
}
