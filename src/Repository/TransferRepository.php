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

    /**
     * Exemplaires à faire partir de ce site, le PLUS RÉCENT EN PREMIER : l'exemplaire qu'on vient de rendre
     * au guichet apparaît en haut de « À envoyer » (relevé par Zakaria : il était en bas, hors de vue).
     *
     * @return list<Transfer>
     */
    public function findInTransitFrom(Site $site): array
    {
        return $this->findBy(['fromSite' => $site, 'status' => TransferStatus::InTransit], ['sentAt' => 'DESC', 'id' => 'DESC']);
    }

    /** Exemplaires attendus sur ce site. @return list<Transfer> */
    public function findInTransitTo(Site $site): array
    {
        return $this->findBy(['toSite' => $site, 'status' => TransferStatus::InTransit], ['sentAt' => 'ASC']);
    }
}
