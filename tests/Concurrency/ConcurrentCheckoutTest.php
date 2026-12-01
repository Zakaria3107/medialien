<?php

declare(strict_types=1);

namespace App\Tests\Concurrency;

use App\Entity\Loan;
use App\Tests\Support\ServiceTestCase;
use DAMA\DoctrineTestBundle\Doctrine\DBAL\StaticDriver;
use Symfony\Component\Process\Process;

/**
 * Deux bibliothécaires prêtent le MÊME exemplaire au même moment, à deux adhérents différents.
 *
 * Mise en scène : deux processus PHP séparés (= deux guichets, deux connexions MySQL) lancent
 * app:loan:checkout en même temps. Chacun marque une pause de 1,5 s APRÈS ses vérifications :
 * sans verrou, les deux verraient « disponible » et créeraient chacun un prêt.
 * Avec le verrou PESSIMISTIC_WRITE, le second attend la fin du premier, relit l'exemplaire
 * (désormais « emprunté ») et refuse. Résultat attendu : un seul succès, un seul prêt.
 */
final class ConcurrentCheckoutTest extends ServiceTestCase
{
    public function testTwoSimultaneousCheckoutsOfTheSameCopyOnlyOneSucceeds(): void
    {
        [, [$copy]] = $this->data->workWithCopies('Les Misérables', [$this->data->talborjt]);
        $salma = $this->data->member('Salma');
        $omar = $this->data->member('Omar');

        // Les processus ont leur propre connexion : les données doivent être réellement enregistrées.
        StaticDriver::commit();
        try {
            $desks = [];
            foreach ([$salma, $omar] as $member) {
                $process = new Process(
                    ['php', 'bin/console', 'app:loan:checkout', $copy->getBarcode(), $member->getCardNumber(), 'Talborjt', '--pause-ms=1500'],
                    \dirname(__DIR__, 2),
                    ['APP_ENV' => 'test'],
                    timeout: 60,
                );
                $process->start();
                $desks[] = $process;
            }
            foreach ($desks as $process) {
                $process->wait();
            }

            $exitCodes = array_map(static fn (Process $p): ?int => $p->getExitCode(), $desks);
            sort($exitCodes);
            self::assertSame([0, 1], $exitCodes, 'Un guichet doit réussir et l\'autre être refusé. Sorties : '
                .implode(' | ', array_map(static fn (Process $p): string => trim($p->getOutput().$p->getErrorOutput()), $desks)));

            $refused = array_values(array_filter($desks, static fn (Process $p): bool => 1 === $p->getExitCode()))[0];
            self::assertStringContainsString('Exemplaire non disponible', $refused->getOutput());

            $this->em->clear();
            self::assertSame(1, $this->em->getRepository(Loan::class)->count(['copy' => $copy->getId()]));
        } finally {
            $this->deleteCommittedData();
            StaticDriver::beginTransaction();
        }
    }

    /** Efface ce que le test a réellement enregistré (hors transaction DAMA). */
    private function deleteCommittedData(): void
    {
        $connection = $this->em->getConnection();
        foreach (['loan', 'fine', 'reservation', 'transfer', 'copy', 'edition_contributor', 'edition', 'work_contributor', 'work', '`member`', 'app_user', 'plan', 'site'] as $table) {
            $connection->executeStatement("DELETE FROM {$table}"); // hors transaction : validé aussitôt
        }
    }
}
