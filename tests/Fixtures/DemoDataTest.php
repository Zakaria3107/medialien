<?php

declare(strict_types=1);

namespace App\Tests\Fixtures;

use App\DataFixtures\AppFixtures;
use Doctrine\Common\DataFixtures\Executor\ORMExecutor;
use Doctrine\Common\DataFixtures\Purger\ORMPurger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Les données de démo doivent être IDENTIQUES à chaque rechargement du même jour, quelle que soit l'heure,
 * et le scénario documenté (priorité entre sites sur « Maus ») doit être vrai.
 * Anomalie relevée par Zakaria au checkpoint 3 : le 1er de la file changeait d'un chargement à l'autre.
 */
final class DemoDataTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    public function testTwoLoadsTheSameDayAtDifferentHoursGiveTheSameData(): void
    {
        $early = $this->loadAt('2026-12-01 05:21:00');
        $late = $this->loadAt('2026-12-01 21:47:00');

        self::assertSame($early, $late);
    }

    /**
     * Relevé par la CI le 02/12 : les données changeaient d'un JOUR à l'autre (pas seulement d'une heure),
     * donc le scénario de DEMO.md n'était vrai que le jour du chargement. Le jour de l'entretien, il doit l'être aussi.
     */
    public function testTwoLoadsOnDifferentDaysGiveTheSameData(): void
    {
        $day1 = $this->loadAt('2026-12-01 09:00:00');
        $day2 = $this->loadAt('2026-12-02 09:00:00');
        $later = $this->loadAt('2027-03-15 09:00:00');

        self::assertSame($day1, $day2);
        self::assertSame($day1, $later);
    }

    public function testDemoScenarioFirstInMausQueuePicksUpAtHayAndSalmaIsSecondAtTalborjt(): void
    {
        $snapshot = $this->loadAt('2026-12-01 09:00:00');

        self::assertSame([['Hay Mohammadi', 'waiting', 'other'], ['Talborjt', 'waiting', 'ML-00001']], $snapshot['mausQueue']);
        self::assertSame([['ML10000348', 'on_loan', 'Talborjt']], $snapshot['mausCopies']);
    }

    /** @return array<string, mixed> empreinte des faits importants de la démo */
    private function loadAt(string $now): array
    {
        self::ensureKernelShutdown();
        self::bootKernel();
        self::mockTime(new \DateTimeImmutable($now, new \DateTimeZone('Africa/Casablanca')));
        $em = self::getContainer()->get(EntityManagerInterface::class);
        (new ORMExecutor($em, new ORMPurger($em)))->execute([self::getContainer()->get(AppFixtures::class)]);
        $db = $em->getConnection();

        $maus = "(SELECT id FROM work WHERE title = 'Maus — l''intégrale')";

        return [
            'counts' => $db->fetchAssociative('SELECT (SELECT COUNT(*) FROM loan) loans, (SELECT COUNT(*) FROM reservation) reservations,
                (SELECT COUNT(*) FROM transfer) transfers, (SELECT COUNT(*) FROM fine) fines, (SELECT SUM(amount_cents) FROM fine) fineTotal'),
            'salmaLoans' => $db->fetchFirstColumn("SELECT c.barcode FROM loan l JOIN copy c ON c.id = l.copy_id JOIN `member` m ON m.id = l.member_id
                WHERE m.card_number = 'ML-00001' AND l.returned_at IS NULL ORDER BY c.barcode"),
            'mausQueue' => array_map(
                static fn (array $r): array => [$r['site'], $r['status'], 'ML-00001' === $r['card'] ? 'ML-00001' : 'other'],
                $db->fetchAllAssociative("SELECT s.name site, r.status, m.card_number card FROM reservation r JOIN site s ON s.id = r.pickup_site_id
                    JOIN `member` m ON m.id = r.member_id WHERE r.work_id = {$maus} AND r.status IN ('waiting', 'ready') ORDER BY r.created_at, r.id"),
            ),
            'mausFirstCard' => $db->fetchOne("SELECT m.card_number FROM reservation r JOIN `member` m ON m.id = r.member_id
                WHERE r.work_id = {$maus} AND r.status = 'waiting' ORDER BY r.created_at, r.id LIMIT 1"),
            'mausCopies' => array_map('array_values', $db->fetchAllAssociative("SELECT c.barcode, c.status, s.name FROM copy c JOIN edition e ON e.id = c.edition_id
                JOIN site s ON s.id = c.current_site_id WHERE e.work_id = {$maus} ORDER BY c.barcode")),
        ];
    }
}
