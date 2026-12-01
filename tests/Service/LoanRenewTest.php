<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Exception\BusinessRuleException;
use App\Tests\Support\ServiceTestCase;

/** Règles de prolongation (LoanService::renew). */
final class LoanRenewTest extends ServiceTestCase
{
    public function testRenewalSetsDueDateToTodayPlusLoanDays(): void
    {
        $member = $this->data->member('Hamza'); // Standard : 21 jours, 1 prolongation
        [, [$copy]] = $this->data->workWithCopies('Samarcande', [$this->data->talborjt]);
        $loan = $this->loans()->checkout($copy, $member, $this->data->talborjt);
        $this->travelDays(10);

        $this->loans()->renew($loan);

        self::assertEquals($this->now()->modify('+21 days'), $this->reload($loan)->getDueAt());
        self::assertSame(1, $loan->getRenewCount());
    }

    public function testRefusedWhenSomeoneIsWaitingForTheDocument(): void
    {
        $member = $this->data->member('Hamza');
        [$work, [$copy]] = $this->data->workWithCopies('Samarcande', [$this->data->talborjt]);
        $loan = $this->loans()->checkout($copy, $member, $this->data->talborjt);
        $this->reservations()->reserve($work, $this->data->member('Zineb'), $this->data->talborjt);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Un autre adhérent attend ce document');
        $this->loans()->renew($loan);
    }

    public function testRefusedBeyondThePlanMaximumOfRenewals(): void
    {
        $member = $this->data->member('Hamza', $this->data->famille); // Famille : 2 prolongations
        [, [$copy]] = $this->data->workWithCopies('Samarcande', [$this->data->talborjt]);
        $loan = $this->loans()->checkout($copy, $member, $this->data->talborjt);
        $this->loans()->renew($loan);
        $this->loans()->renew($loan);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Nombre maximal de prolongations atteint (2 avec la formule Famille)');
        $this->loans()->renew($loan);
    }

    public function testRefusedWhenTheLoanIsOverdue(): void
    {
        $member = $this->data->member('Hamza');
        [, [$copy]] = $this->data->workWithCopies('Samarcande', [$this->data->talborjt]);
        $loan = $this->loans()->checkout($copy, $member, $this->data->talborjt);
        $this->travelDays(22);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Prêt en retard');
        $this->loans()->renew($loan);
    }

    public function testRefusedWhenMemberIsBlockedByUnpaidFines(): void
    {
        $member = $this->data->member('Hamza');
        [, [$copy]] = $this->data->workWithCopies('Samarcande', [$this->data->talborjt]);
        $loan = $this->loans()->checkout($copy, $member, $this->data->talborjt);
        $this->data->unpaidFine($member, 6000);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Pénalités impayées : 60,00 MAD');
        $this->loans()->renew($loan);
    }
}
