<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Work;
use App\Enum\ReservationStatus;
use App\Entity\Site;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Reservation> */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    /**
     * La file d'attente d'une œuvre : réservations en attente SANS exemplaire affecté,
     * dans l'ordre d'arrivée (createdAt, puis id). Commune aux deux sites.
     *
     * @return list<Reservation>
     */
    public function findQueue(Work $work): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.work = :work')
            ->andWhere('r.status = :waiting')
            ->andWhere('r.assignedCopy IS NULL')
            ->setParameter('work', $work)
            ->setParameter('waiting', ReservationStatus::Waiting)
            ->orderBy('r.createdAt', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findFirstInQueue(Work $work): ?Reservation
    {
        return $this->findQueue($work)[0] ?? null;
    }

    /** Quelqu'un attend-il ce document (avec ou sans exemplaire déjà en route) ? */
    public function hasWaiting(Work $work): bool
    {
        return $this->count(['work' => $work, 'status' => ReservationStatus::Waiting]) > 0;
    }

    public function countActive(Member $member): int
    {
        return $this->count(['member' => $member, 'status' => [ReservationStatus::Waiting, ReservationStatus::Ready]]);
    }

    public function hasActive(Member $member, Work $work): bool
    {
        return $this->count(['member' => $member, 'work' => $work, 'status' => [ReservationStatus::Waiting, ReservationStatus::Ready]]) > 0;
    }

    /** La réservation « prête » à laquelle cet exemplaire est mis de côté. */
    public function findReadyForCopy(Copy $copy): ?Reservation
    {
        return $this->findOneBy(['assignedCopy' => $copy, 'status' => ReservationStatus::Ready]);
    }

    /** Rang dans la file (1 = premier). Null si la réservation n'est plus en attente. */
    public function positionInQueue(Reservation $reservation): ?int
    {
        if (ReservationStatus::Waiting !== $reservation->getStatus()) {
            return null;
        }
        if (null !== $reservation->getAssignedCopy()) {
            return 1; // déjà servie, l'exemplaire est en route
        }

        return 1 + (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.work = :work')
            ->andWhere('r.status = :waiting')
            ->andWhere('r.createdAt < :createdAt OR (r.createdAt = :createdAt AND r.id < :id)')
            ->setParameter('work', $reservation->getWork())
            ->setParameter('waiting', ReservationStatus::Waiting)
            ->setParameter('createdAt', $reservation->getCreatedAt())
            ->setParameter('id', $reservation->getId())
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** @return list<Reservation> */
    public function findReadyExpiredAt(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.status = :ready')
            ->andWhere('r.holdUntil < :now')
            ->setParameter('ready', ReservationStatus::Ready)
            ->setParameter('now', $now)
            ->orderBy('r.holdUntil', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<Reservation> */
    public function findForMember(Member $member): array
    {
        return $this->findBy(['member' => $member], ['createdAt' => 'DESC']);
    }

    /**
     * Réservations expirées depuis $since (non retirées à temps) qui devaient être retirées sur ce site.
     *
     * @return list<Reservation>
     */
    public function findExpiredAtSince(Site $site, \DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.pickupSite = :site')
            ->andWhere('r.status = :expired')
            ->andWhere('r.closedAt >= :since')
            ->setParameter('site', $site)
            ->setParameter('expired', ReservationStatus::Expired)
            ->setParameter('since', $since)
            ->orderBy('r.closedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** Réservations prêtes (exemplaire mis de côté) à retirer sur ce site. @return list<Reservation> */
    public function findReadyAt(Site $site): array
    {
        return $this->findBy(['pickupSite' => $site, 'status' => ReservationStatus::Ready], ['holdUntil' => 'ASC']);
    }
}
