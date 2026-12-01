<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Site;
use App\Entity\Work;
use App\Enum\CopyStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Copy> */
class CopyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Copy::class);
    }

    /** Un exemplaire disponible de l'œuvre, sur un site donné (ou n'importe où si $site est null). */
    public function findOneAvailable(Work $work, ?Site $site = null): ?Copy
    {
        $qb = $this->createQueryBuilder('c')
            ->join('c.edition', 'e')
            ->where('e.work = :work')
            ->andWhere('c.status = :available')
            ->setParameter('work', $work)
            ->setParameter('available', CopyStatus::Available)
            ->orderBy('c.id', 'ASC')
            ->setMaxResults(1);
        if (null !== $site) {
            $qb->andWhere('c.currentSite = :site')->setParameter('site', $site);
        }

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function findOneByBarcode(string $barcode): ?Copy
    {
        return $this->findOneBy(['barcode' => trim($barcode)]);
    }
}
