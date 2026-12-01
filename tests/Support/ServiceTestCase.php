<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Service\LoanService;
use App\Service\ReservationService;
use App\Service\TransferService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Base des tests de règles métier : vraie base MySQL de test (transaction annulée après chaque test)
 * et horloge simulée, pour tester retards et expirations sans attendre.
 */
abstract class ServiceTestCase extends KernelTestCase
{
    use ClockSensitiveTrait;

    /** « Aujourd'hui » dans tous les tests : lundi 1er décembre 2026, 10 h, heure du Maroc. */
    protected const NOW = '2026-12-01 10:00:00';

    protected EntityManagerInterface $em;
    protected MockClock $clock;
    protected TestData $data;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->clock = self::mockTime(new \DateTimeImmutable(self::NOW, new \DateTimeZone('Africa/Casablanca')));
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->data = new TestData($this->em, $this->clock->now());
    }

    protected function now(): \DateTimeImmutable
    {
        return $this->clock->now();
    }

    /** Fait avancer le temps de N jours (ex. pour simuler un retour en retard). */
    protected function travelDays(int $days): void
    {
        $this->clock->modify(sprintf('%+d days', $days));
    }

    protected function loans(): LoanService
    {
        return self::getContainer()->get(LoanService::class);
    }

    protected function reservations(): ReservationService
    {
        return self::getContainer()->get(ReservationService::class);
    }

    protected function transfers(): TransferService
    {
        return self::getContainer()->get(TransferService::class);
    }

    /** Relit une entité depuis la base (vérifie ce qui a vraiment été enregistré). */
    protected function reload(object $entity): object
    {
        $this->em->flush();
        $this->em->refresh($entity);

        return $entity;
    }
}
