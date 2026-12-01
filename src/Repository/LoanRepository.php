<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Loan;
use App\Entity\Member;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Loan> */
class LoanRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Loan::class);
    }

    public function countOpenLoans(Member $member): int
    {
        return $this->count(['member' => $member, 'returnedAt' => null]);
    }

    public function findOpenLoanForCopy(Copy $copy): ?Loan
    {
        return $this->findOneBy(['copy' => $copy, 'returnedAt' => null]);
    }

    /** @return list<Loan> */
    public function findOpenLoans(Member $member): array
    {
        return $this->findBy(['member' => $member, 'returnedAt' => null], ['dueAt' => 'ASC']);
    }

    /** @return list<Loan> */
    public function findReturnedLoans(Member $member): array
    {
        return $this->createQueryBuilder('l')
            ->where('l.member = :member')
            ->andWhere('l.returnedAt IS NOT NULL')
            ->setParameter('member', $member)
            ->orderBy('l.returnedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
