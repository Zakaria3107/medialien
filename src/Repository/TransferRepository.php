<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Transfer;
use App\Entity\Site;
use App\Enum\TransferStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Transfer> */
class TransferRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Transfer::class);
    }

    /** Exemplaires partis (ou à faire partir) de ce site. @return list<Transfer> */
    public function findInTransitFrom(Site $site): array
    {
        return $this->findBy(['fromSite' => $site, 'status' => TransferStatus::InTransit], ['sentAt' => 'ASC']);
    }

    /** Exemplaires attendus sur ce site. @return list<Transfer> */
    public function findInTransitTo(Site $site): array
    {
        return $this->findBy(['toSite' => $site, 'status' => TransferStatus::InTransit], ['sentAt' => 'ASC']);
    }
}
