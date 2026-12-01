<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Fine;
use App\Entity\Member;
use App\Enum\FineStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Fine> */
class FineRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Fine::class);
    }

    /** Total des pénalités impayées d'un adhérent, en centimes. */
    public function sumUnpaidCents(Member $member): int
    {
        return (int) $this->createQueryBuilder('f')
            ->select('COALESCE(SUM(f.amountCents), 0)')
            ->where('f.member = :member')
            ->andWhere('f.status = :unpaid')
            ->setParameter('member', $member)
            ->setParameter('unpaid', FineStatus::Unpaid)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** @return list<Fine> */
    public function findForMember(Member $member): array
    {
        return $this->findBy(['member' => $member], ['createdAt' => 'DESC']);
    }
}
