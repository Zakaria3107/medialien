<?php

declare(strict_types=1);

namespace App\Command;

use App\Exception\BusinessRuleException;
use App\Repository\CopyRepository;
use App\Repository\MemberRepository;
use App\Repository\SiteRepository;
use App\Service\LoanService;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Prêt en ligne de commande (code-barres + n° de carte), comme au guichet.
 * Sert surtout au test de concurrence : deux processus lancés en même temps = deux guichets.
 */
#[AsCommand(name: 'app:loan:checkout', description: 'Prête un exemplaire à un adhérent')]
final class CheckoutCommand
{
    public function __construct(
        private readonly LoanService $loanService,
        private readonly CopyRepository $copies,
        private readonly MemberRepository $members,
        private readonly SiteRepository $sites,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Code-barres de l\'exemplaire')] string $barcode,
        #[Argument('Numéro de carte de l\'adhérent')] string $card,
        #[Argument('Site du guichet')] string $site,
        #[Option('Pause simulée en ms après les vérifications (démonstration du verrou)')] int $pauseMs = 0,
    ): int {
        $copy = $this->copies->findOneByBarcode($barcode);
        $member = $this->members->findOneBy(['cardNumber' => $card]);
        $desk = $this->sites->findOneBy(['name' => $site]);
        if (null === $copy || null === $member || null === $desk) {
            $io->error('Exemplaire, adhérent ou site introuvable.');

            return Command::INVALID;
        }

        try {
            $loan = $this->loanService->checkout($copy, $member, $desk, $pauseMs);
        } catch (BusinessRuleException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        $io->success(sprintf('Prêt enregistré : à rendre le %s.', $loan->getDueAt()->format('d/m/Y')));

        return Command::SUCCESS;
    }
}
