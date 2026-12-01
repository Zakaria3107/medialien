<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Fine;
use App\Entity\Loan;

/** Résultat d'un retour : le prêt clos, la pénalité éventuelle et la consigne pour l'exemplaire. */
final class ReturnResult
{
    public function __construct(
        public readonly Loan $loan,
        public readonly ?Fine $lateFine,
        public readonly Allocation $allocation,
    ) {
    }
}
