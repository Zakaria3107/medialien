<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Vérifie que la base est dans l'ÉTAT INITIAL décrit par docs/DEMO.md (à lancer avant chaque répétition).
 * Ne modifie rien. Code de sortie 1 si un point ne correspond pas : il faut alors recharger les données.
 */
#[AsCommand(name: 'app:demo:check', description: 'Vérifie que les données correspondent à l\'état initial de docs/DEMO.md')]
final class DemoCheckCommand
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $maus = "(SELECT id FROM work WHERE title = 'Maus — l''intégrale')";
        $checks = [
            'ML10000348 (Maus) emprunté, à Talborjt' => [
                "SELECT CONCAT(c.status, ' @ ', s.name, ' / prêt en cours : ', (SELECT COUNT(*) FROM loan l WHERE l.copy_id = c.id AND l.returned_at IS NULL))
                 FROM copy c JOIN site s ON s.id = c.current_site_id WHERE c.barcode = 'ML10000348'",
                'on_loan @ Talborjt / prêt en cours : 1',
            ],
            'File de Maus : 1re Kenza Sqalli (ML-00020, Hay), 2e Salma (ML-00001, Talborjt)' => [
                "SELECT GROUP_CONCAT(CONCAT(m.card_number, ' ', s.name) ORDER BY r.created_at, r.id SEPARATOR ' > ')
                 FROM reservation r JOIN `member` m ON m.id = r.member_id JOIN site s ON s.id = r.pickup_site_id
                 WHERE r.work_id = {$maus} AND r.status = 'waiting'",
                'ML-00020 Hay Mohammadi > ML-00001 Talborjt',
            ],
            'Salma : 3 prêts en cours, dont ML10000010 en retard' => [
                "SELECT CONCAT(COUNT(*), ' prêts ; en retard : ', COALESCE(GROUP_CONCAT(IF(DATE(l.due_at) < CURDATE(), c.barcode, NULL)), 'aucun'))
                 FROM loan l JOIN copy c ON c.id = l.copy_id JOIN `member` m ON m.id = l.member_id
                 WHERE m.card_number = 'ML-00001' AND l.returned_at IS NULL",
                '3 prêts ; en retard : ML10000010',
            ],
            'Salma : 8 MAD impayés' => [
                "SELECT CONCAT(COALESCE(SUM(f.amount_cents), 0) / 100) FROM fine f JOIN `member` m ON m.id = f.member_id
                 WHERE m.card_number = 'ML-00001' AND f.status = 'unpaid'",
                '8.0000',
            ],
            'Yassine (ML-00002) : 54 MAD impayés (bloqué)' => [
                "SELECT CONCAT(COALESCE(SUM(f.amount_cents), 0) / 100) FROM fine f JOIN `member` m ON m.id = f.member_id
                 WHERE m.card_number = 'ML-00002' AND f.status = 'unpaid'",
                '54.0000',
            ],
            'Mise de côté dépassée de Kenza Tazi (ML-00087, Vol de nuit, Hay) encore à traiter' => [
                "SELECT COUNT(*) FROM reservation r JOIN `member` m ON m.id = r.member_id
                 WHERE m.card_number = 'ML-00087' AND r.status = 'ready' AND r.hold_until < NOW()",
                '1',
            ],
            'Aucune action manuelle depuis le chargement' => [
                "SELECT (SELECT COUNT(*) FROM loan WHERE SECOND(loaned_at) <> 0 OR SECOND(returned_at) <> 0)
                      + (SELECT COUNT(*) FROM reservation WHERE SECOND(closed_at) <> 0)
                      + (SELECT COUNT(*) FROM transfer WHERE SECOND(sent_at) <> 0)",
                '0',
            ],
        ];

        $rows = [];
        $ok = true;
        foreach ($checks as $label => [$sql, $expected]) {
            $actual = (string) $this->db->fetchOne($sql);
            $pass = $actual === $expected;
            $ok = $ok && $pass;
            $rows[] = [$pass ? '✔' : '✘', $label, $pass ? '' : sprintf('attendu « %s », obtenu « %s »', $expected, $actual)];
        }
        $io->table(['', 'Point de départ de docs/DEMO.md', 'Écart'], $rows);

        if (!$ok) {
            $io->error('La base n\'est plus dans l\'état initial de la démo : relancer « composer demo-reset ».');

            return Command::FAILURE;
        }
        $io->success('Base prête pour la démonstration.');

        return Command::SUCCESS;
    }
}
