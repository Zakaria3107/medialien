<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\CopyStatus;
use App\Enum\WorkType;
use App\Service\StatisticsService;
use App\Tests\Support\ServiceTestCase;

/**
 * Les trois statistiques (N3) sur un petit jeu de données dont on connaît les résultats à la main :
 *
 *   Œuvre          Type   Exemplaires              Prêts dans la période   Prêt hors période
 *   Germinal       livre  2 Talborjt (+1 perdu)    3 (Talborjt)            —
 *   Désert         livre  1 Hay Mohammadi          1 (Hay)                 —
 *   Persepolis     BD     1 Talborjt               1 (Talborjt)            1 (il y a 2 ans)
 *   Ancienne BD    BD     1 Talborjt               0                       1 (il y a 2 ans)
 *   Timbuktu       DVD    1 Hay Mohammadi          0                       0  → jamais emprunté
 */
final class StatisticsServiceTest extends ServiceTestCase
{
    private \DateTimeImmutable $from;

    protected function setUp(): void
    {
        parent::setUp();
        $d = $this->data;
        $this->from = $this->now()->modify('-12 months');
        $member = $d->member('Lecteur');

        [, [$g1, $g2, $gLost]] = $d->workWithCopies('Germinal', [$d->talborjt, $d->talborjt, $d->talborjt]);
        $gLost->setStatus(CopyStatus::Lost); // hors stock : ne compte pas dans le dénominateur
        [, [$desert]] = $d->workWithCopies('Désert', [$d->hay]);
        [, [$persepolis]] = $d->typedWorkWithCopies('Persepolis', WorkType::Comic, [$d->talborjt]);
        [, [$oldComic]] = $d->typedWorkWithCopies('Ancienne BD', WorkType::Comic, [$d->talborjt]);
        $d->typedWorkWithCopies('Timbuktu', WorkType::Dvd, [$d->hay]);

        $at = fn (string $ago): \DateTimeImmutable => $this->now()->modify($ago);
        $d->pastLoan($g1, $member, $at('-100 days'), $at('-90 days'));
        $d->pastLoan($g1, $member, $at('-60 days'), $at('-50 days'));
        $d->pastLoan($g2, $member, $at('-30 days'), $at('-20 days'));
        $d->pastLoan($desert, $member, $at('-40 days'), $at('-35 days'));
        $d->pastLoan($persepolis, $member, $at('-10 days'), $at('-5 days'));
        $d->pastLoan($persepolis, $member, $at('-2 years'), $at('-2 years +10 days'));
        $d->pastLoan($oldComic, $member, $at('-2 years'), $at('-2 years +10 days'));
    }

    public function testRotationRateIsLoansDividedByCopiesInStockPerTypeAndSite(): void
    {
        $rotation = $this->stats()->rotation($this->from, $this->now());

        $rate = [];
        foreach ($rotation['rows'] as $row) {
            $rate[$row['type']->value.'@'.$row['site']->getName()] = [$row['loans'], $row['copies'], $row['rate']];
        }
        self::assertSame([3, 2, 1.5], $rate['book@Talborjt']);      // 3 prêts / 2 exemplaires (le perdu ne compte pas)
        self::assertSame([1, 1, 1.0], $rate['book@Hay Mohammadi']);
        self::assertSame([1, 2, 0.5], $rate['comic@Talborjt']);      // le prêt d'il y a 2 ans est hors période
        self::assertSame([0, 1, 0.0], $rate['dvd@Hay Mohammadi']);
        self::assertSame([0, 0, null], $rate['dvd@Talborjt']);       // aucun exemplaire : pas de taux

        self::assertSame(['loans' => 4, 'copies' => 3, 'rate' => 1.33], $rotation['byType']['book']);
        self::assertSame(['loans' => 5, 'copies' => 6, 'rate' => 0.83], $rotation['total']);
    }

    public function testTopBorrowedIsOrderedByLoanCountThenTitle(): void
    {
        $top = $this->stats()->topBorrowed($this->from, $this->now(), 10);

        $summary = array_map(static fn (array $r): string => $r['work']->getTitle().':'.$r['loans'], $top);
        self::assertSame(['Germinal:3', 'Désert:1', 'Persepolis:1'], $summary);
    }

    public function testTopBorrowedRespectsTheLimit(): void
    {
        self::assertCount(1, $this->stats()->topBorrowed($this->from, $this->now(), 1));
    }

    public function testNeverBorrowedListsOnlyWorksWithoutAnyLoanEver(): void
    {
        $never = $this->stats()->neverBorrowed();

        // « Ancienne BD » a été empruntée il y a 2 ans : elle n'est PAS « jamais empruntée ».
        self::assertSame(['Timbuktu:1'], array_map(static fn (array $r): string => $r['work']->getTitle().':'.$r['copies'], $never));
    }

    private function stats(): StatisticsService
    {
        return self::getContainer()->get(StatisticsService::class);
    }
}
