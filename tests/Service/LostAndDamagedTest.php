<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\CopyStatus;
use App\Enum\DamageLevel;
use App\Enum\FineType;
use App\Exception\BusinessRuleException;
use App\Tests\Support\ServiceTestCase;

/** Exemplaires perdus ou abîmés : pénalité, statut, sortie du stock prêtable. */
final class LostAndDamagedTest extends ServiceTestCase
{
    public function testLostCopyIsBilledAtReplacementPriceAndLeavesTheStock(): void
    {
        $member = $this->data->member('Imane');
        [, [$copy]] = $this->data->workWithCopies('Belle du Seigneur', [$this->data->talborjt], replacementPriceCents: 11000);
        $loan = $this->loans()->checkout($copy, $member, $this->data->talborjt);
        $this->travelDays(30);

        $fine = $this->loans()->declareLost($loan);

        self::assertNotNull($fine);
        self::assertSame(FineType::Lost, $fine->getType());
        self::assertSame(11000, $fine->getAmountCents()); // prix de remplacement, pas d'amende de retard en plus
        self::assertFalse($this->reload($loan)->isOpen());
        self::assertSame(CopyStatus::Lost, $this->reload($copy)->getStatus());
    }

    public function testDamagedCopyIsBilledFlatFeePlusLatenessAndLeavesTheStock(): void
    {
        $member = $this->data->member('Imane');
        [, [$copy]] = $this->data->workWithCopies('Persepolis', [$this->data->talborjt]);
        $this->loans()->checkout($copy, $member, $this->data->talborjt);
        $this->travelDays(21 + 3);

        $fines = $this->loans()->returnDamaged($copy, $this->data->talborjt, DamageLevel::Major);

        $amounts = array_map(static fn ($f): array => [$f->getType(), $f->getAmountCents()], $fines);
        self::assertSame([[FineType::Late, 600], [FineType::Damaged, 5000]], $amounts);
        self::assertSame(CopyStatus::Damaged, $this->reload($copy)->getStatus());
    }

    public function testMinorDamageCosts20Mad(): void
    {
        $member = $this->data->member('Imane');
        [, [$copy]] = $this->data->workWithCopies('Persepolis', [$this->data->talborjt]);
        $this->loans()->checkout($copy, $member, $this->data->talborjt);

        $fines = $this->loans()->returnDamaged($copy, $this->data->talborjt, DamageLevel::Minor);

        self::assertCount(1, $fines);
        self::assertSame(2000, $fines[0]->getAmountCents());
    }

    public function testDamagedCopyCannotBeBorrowedAnymore(): void
    {
        [, [$copy]] = $this->data->workWithCopies('Persepolis', [$this->data->talborjt]);
        $this->loans()->checkout($copy, $this->data->member('Imane'), $this->data->talborjt);
        $this->loans()->returnDamaged($copy, $this->data->talborjt, DamageLevel::Minor);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Exemplaire non disponible (statut : Abîmé)');
        $this->loans()->checkout($copy, $this->data->member('Reda'), $this->data->talborjt);
    }
}
