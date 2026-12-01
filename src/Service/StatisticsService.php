<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Site;
use App\Entity\Work;
use App\Enum\CopyStatus;
use App\Enum\WorkType;
use App\Repository\SiteRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Les trois statistiques demandées, sur une période :
 * - taux de rotation = nombre de prêts / nombre d'exemplaires en stock (par type et par site) ;
 * - top des œuvres les plus empruntées ;
 * - œuvres jamais empruntées (depuis toujours).
 */
final class StatisticsService
{
    /** Exemplaires qui ne comptent plus dans le stock prêtable. */
    private const OUT_OF_STOCK = [CopyStatus::Lost, CopyStatus::Damaged, CopyStatus::Withdrawn];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SiteRepository $sites,
    ) {
    }

    /**
     * Rotation par type × site, avec totaux. Les prêts sont comptés sur le site où ils ont été faits,
     * les exemplaires sur leur site d'origine.
     *
     * @return array{rows: list<array{type: WorkType, site: Site, loans: int, copies: int, rate: ?float}>, byType: array<string, array{loans: int, copies: int, rate: ?float}>, bySite: array<int, array{site: Site, loans: int, copies: int, rate: ?float}>, total: array{loans: int, copies: int, rate: ?float}}
     */
    public function rotation(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $loans = $this->em->createQueryBuilder()
            ->select('w.type AS type', 'IDENTITY(l.loanSite) AS siteId', 'COUNT(l.id) AS n')
            ->from(Loan::class, 'l')->join('l.copy', 'c')->join('c.edition', 'e')->join('e.work', 'w')
            ->where('l.loanedAt >= :from')->andWhere('l.loanedAt < :to')
            ->groupBy('w.type', 'siteId')
            ->setParameter('from', $from)->setParameter('to', $to)
            ->getQuery()->getArrayResult();

        $copies = $this->em->createQueryBuilder()
            ->select('w.type AS type', 'IDENTITY(c.homeSite) AS siteId', 'COUNT(c.id) AS n')
            ->from(Copy::class, 'c')->join('c.edition', 'e')->join('e.work', 'w')
            ->where('c.status NOT IN (:out)')
            ->groupBy('w.type', 'siteId')
            ->setParameter('out', self::OUT_OF_STOCK)
            ->getQuery()->getArrayResult();

        $count = static function (array $rows): array {
            $map = [];
            foreach ($rows as $row) {
                $type = $row['type'] instanceof WorkType ? $row['type']->value : (string) $row['type'];
                $map[$type][(int) $row['siteId']] = (int) $row['n'];
            }

            return $map;
        };
        $loanMap = $count($loans);
        $copyMap = $count($copies);

        $result = ['rows' => [], 'byType' => [], 'bySite' => [], 'total' => ['loans' => 0, 'copies' => 0, 'rate' => null]];
        foreach ($this->sites->findBy([], ['name' => 'ASC']) as $site) {
            $result['bySite'][(int) $site->getId()] = ['site' => $site, 'loans' => 0, 'copies' => 0, 'rate' => null];
        }
        foreach (WorkType::cases() as $type) {
            $result['byType'][$type->value] = ['loans' => 0, 'copies' => 0, 'rate' => null];
            foreach ($result['bySite'] as $siteId => $siteRow) {
                $l = $loanMap[$type->value][$siteId] ?? 0;
                $c = $copyMap[$type->value][$siteId] ?? 0;
                $result['rows'][] = ['type' => $type, 'site' => $siteRow['site'], 'loans' => $l, 'copies' => $c, 'rate' => self::rate($l, $c)];
                $result['byType'][$type->value]['loans'] += $l;
                $result['byType'][$type->value]['copies'] += $c;
                $result['bySite'][$siteId]['loans'] += $l;
                $result['bySite'][$siteId]['copies'] += $c;
                $result['total']['loans'] += $l;
                $result['total']['copies'] += $c;
            }
        }
        foreach ($result['byType'] as &$row) {
            $row['rate'] = self::rate($row['loans'], $row['copies']);
        }
        unset($row);
        foreach ($result['bySite'] as &$row) {
            $row['rate'] = self::rate($row['loans'], $row['copies']);
        }
        unset($row);
        $result['total']['rate'] = self::rate($result['total']['loans'], $result['total']['copies']);

        return $result;
    }

    /**
     * Œuvres les plus empruntées sur la période (à égalité : ordre alphabétique).
     *
     * @return list<array{work: Work, loans: int}>
     */
    public function topBorrowed(\DateTimeImmutable $from, \DateTimeImmutable $to, int $limit = 10): array
    {
        $rows = $this->em->createQueryBuilder()
            ->select('w AS work', 'COUNT(l.id) AS loans')
            ->from(Work::class, 'w')
            ->join(Edition::class, 'e', 'WITH', 'e.work = w')
            ->join(Copy::class, 'c', 'WITH', 'c.edition = e')
            ->join(Loan::class, 'l', 'WITH', 'l.copy = c')
            ->where('l.loanedAt >= :from')->andWhere('l.loanedAt < :to')
            ->groupBy('w.id')
            ->orderBy('loans', 'DESC')->addOrderBy('w.title', 'ASC')
            ->setParameter('from', $from)->setParameter('to', $to)
            ->setMaxResults($limit)
            ->getQuery()->getResult();

        return array_map(static fn (array $r): array => ['work' => $r['work'], 'loans' => (int) $r['loans']], $rows);
    }

    /**
     * Œuvres dont aucun exemplaire n'a jamais été emprunté, avec leur nombre d'exemplaires en stock.
     *
     * @return list<array{work: Work, copies: int}>
     */
    public function neverBorrowed(): array
    {
        $rows = $this->em->createQueryBuilder()
            ->select('w AS work', 'COUNT(c.id) AS copies')
            ->from(Work::class, 'w')
            ->leftJoin(Edition::class, 'e', 'WITH', 'e.work = w')
            ->leftJoin(Copy::class, 'c', 'WITH', 'c.edition = e AND c.status NOT IN (:out)')
            ->where('NOT EXISTS (SELECT 1 FROM '.Loan::class.' l JOIN l.copy lc JOIN lc.edition le WHERE le.work = w)')
            ->groupBy('w.id')
            ->orderBy('w.title', 'ASC')
            ->setParameter('out', self::OUT_OF_STOCK)
            ->getQuery()->getResult();

        return array_map(static fn (array $r): array => ['work' => $r['work'], 'copies' => (int) $r['copies']], $rows);
    }

    private static function rate(int $loans, int $copies): ?float
    {
        return $copies > 0 ? round($loans / $copies, 2) : null;
    }
}
