<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Site;
use App\Entity\Transfer;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use App\Exception\BusinessRuleException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Réception d'un transfert sur le site d'arrivée.
 * Si le transfert servait une réservation toujours en attente, l'exemplaire est mis de côté
 * pour ce réservant ; sinon il est réattribué comme n'importe quel exemplaire libéré.
 */
final class TransferService
{
    use TransactionalTrait;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ReservationService $reservationService,
        private readonly ClockInterface $clock,
    ) {
    }

    public function receive(Transfer $transfer, Site $site): Allocation
    {
        return $this->transactional(function () use ($transfer, $site): Allocation {
            if (TransferStatus::Received === $transfer->getStatus()) {
                throw new BusinessRuleException('Ce transfert a déjà été réceptionné.');
            }
            if ($transfer->getToSite() !== $site) {
                throw new BusinessRuleException(sprintf('Ce transfert est destiné à %s.', $transfer->getToSite()->getName()));
            }

            $copy = $transfer->getCopy();
            $this->em->refresh($copy, LockMode::PESSIMISTIC_WRITE);
            $now = $this->clock->now();
            $transfer->markReceived($now);
            $copy->setCurrentSite($site);

            $reservation = $transfer->getReservation();
            if (null !== $reservation
                && ReservationStatus::Waiting === $reservation->getStatus()
                && $reservation->getAssignedCopy() === $copy) {
                $copy->setStatus(CopyStatus::OnHold);
                $reservation->markReady($copy, $now);
                $this->em->flush();

                return Allocation::holdFor($reservation);
            }

            // Retour au site d'origine, ou réservation annulée entre-temps : l'exemplaire est libre ici.
            return $this->reservationService->allocateFreedCopy($copy, $site);
        });
    }
}
