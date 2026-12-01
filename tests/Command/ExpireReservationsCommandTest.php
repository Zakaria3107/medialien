<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Enum\ReservationStatus;
use App\Tests\Support\ServiceTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class ExpireReservationsCommandTest extends ServiceTestCase
{
    public function testCommandExpiresUncollectedReservations(): void
    {
        [$work, [$copy]] = $this->data->workWithCopies('Une si longue lettre', [$this->data->talborjt]);
        $this->data->openLoan($copy, $this->data->member('Rachid'), $this->now()->modify('-2 days'));
        $reservation = $this->reservations()->reserve($work, $this->data->member('Kenza'), $this->data->talborjt);
        $this->loans()->returnCopy($copy, $this->data->talborjt);
        $this->travelDays(6);

        $tester = new CommandTester((new Application(self::$kernel))->find('app:reservations:expire'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 réservation(s) expirée(s)', $tester->getDisplay());
        self::assertSame(ReservationStatus::Expired, $this->reload($reservation)->getStatus());
    }
}
