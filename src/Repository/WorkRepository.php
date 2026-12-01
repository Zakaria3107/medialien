<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Site;
use App\Entity\Work;
use App\Enum\CopyStatus;
use App\Enum\WorkType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Work> */
class WorkRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Work::class);
    }

    /**
     * Recherche du catalogue public : texte libre (titre, auteur ou ISBN), type, site.
     * Le filtre « site » garde les œuvres ayant au moins un exemplaire en stock sur ce site.
     *
     * @return Paginator<Work>
     */
    public function search(?string $text, ?WorkType $type, ?Site $site, int $page, int $perPage = 20): Paginator
    {
        $qb = $this->createQueryBuilder('w')
            ->orderBy('w.title', 'ASC')
            ->setFirstResult(max(0, $page - 1) * $perPage)
            ->setMaxResults($perPage);

        $text = trim((string) $text);
        if ('' !== $text) {
            $isbn = preg_replace('/[^0-9Xx]/', '', $text);
            $condition = 'w.title LIKE :text OR EXISTS (SELECT 1 FROM App\Entity\WorkContributor wc JOIN wc.contributor c WHERE wc.work = w AND c.fullName LIKE :text)';
            if (\strlen((string) $isbn) >= 10) {
                $condition .= ' OR EXISTS (SELECT 1 FROM App\Entity\Edition ei WHERE ei.work = w AND ei.isbn = :isbn)';
                $qb->setParameter('isbn', $isbn);
            }
            $qb->andWhere($condition)->setParameter('text', '%'.addcslashes($text, '%_').'%');
        }
        if (null !== $type) {
            $qb->andWhere('w.type = :type')->setParameter('type', $type);
        }
        if (null !== $site) {
            $qb->andWhere('EXISTS (SELECT 1 FROM App\Entity\Copy cs JOIN cs.edition es WHERE es.work = w AND cs.currentSite = :site AND cs.status NOT IN (:outOfStock))')
                ->setParameter('site', $site)
                ->setParameter('outOfStock', [CopyStatus::Lost, CopyStatus::Damaged, CopyStatus::Withdrawn]);
        }

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }

    /**
     * Exemplaires disponibles par œuvre et par site, pour une liste d'œuvres (une seule requête).
     *
     * @param list<Work> $works
     *
     * @return array<int, array<int, int>> [workId][siteId] => nombre d'exemplaires disponibles
     */
    public function availableCountsBySite(array $works): array
    {
        if ([] === $works) {
            return [];
        }
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(e.work) AS workId', 'IDENTITY(c.currentSite) AS siteId', 'COUNT(c.id) AS n')
            ->from(Copy::class, 'c')
            ->join('c.edition', 'e')
            ->where('e.work IN (:works)')
            ->andWhere('c.status = :available')
            ->groupBy('workId', 'siteId')
            ->setParameter('works', $works)
            ->setParameter('available', CopyStatus::Available)
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['workId']][(int) $row['siteId']] = (int) $row['n'];
        }

        return $counts;
    }
}
