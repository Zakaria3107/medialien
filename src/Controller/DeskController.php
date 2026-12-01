<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Loan;
use App\Entity\Site;
use App\Entity\Transfer;
use App\Entity\User;
use App\Enum\DamageLevel;
use App\Exception\BusinessRuleException;
use App\Repository\CopyRepository;
use App\Repository\LoanRepository;
use App\Repository\MemberRepository;
use App\Repository\ReservationRepository;
use App\Repository\SiteRepository;
use App\Repository\TransferRepository;
use App\Service\LoanService;
use App\Service\ReservationService;
use App\Service\TransferService;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Guichet du bibliothécaire, pensé pour aller vite : prêt et retour au code-barres,
 * consigne immédiate au retour, listes du jour pour SON site (mises de côté, transferts, retards).
 */
#[Route('/guichet')]
#[IsGranted(User::ROLE_LIBRARIAN)]
final class DeskController extends AbstractController
{
    public function __construct(
        private readonly CopyRepository $copies,
        private readonly SiteRepository $sites,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'desk_home', methods: ['GET'])]
    public function home(Request $request, ReservationRepository $reservations, TransferRepository $transfers, LoanRepository $loans, ReservationService $reservationService): Response
    {
        $site = $this->currentSite($request);

        // Les mises de côté non retirées à temps sont traitées dès l'ouverture du guichet (DECISIONS D20) :
        // le bibliothécaire voit tout de suite à qui va l'exemplaire, sans dépendre d'un cron.
        foreach ($reservationService->expireOverdue() as $expired) {
            $this->addFlash('warning', sprintf('Délai dépassé : la réservation de %s pour « %s » a expiré ; l\'exemplaire %s est passé au suivant.',
                $expired->getMember()->getFullName(), $expired->getWork()->getTitle(), $expired->getAssignedCopy()?->getBarcode()));
        }

        return $this->render('desk/home.html.twig', [
            'site' => $site,
            'sites' => $this->sites->findBy([], ['name' => 'ASC']),
            'now' => $this->clock->now(),
            'readyReservations' => $reservations->findReadyAt($site),
            'outgoing' => $transfers->findInTransitFrom($site),
            'incoming' => $transfers->findInTransitTo($site),
            'overdue' => $loans->findOverdue($this->clock->now(), $site),
            'damageLevels' => DamageLevel::cases(),
        ]);
    }

    #[Route('/pret', name: 'desk_checkout', methods: ['POST'])]
    public function checkout(Request $request, MemberRepository $members, LoanService $loanService): Response
    {
        $this->assertCsrf('desk', $request);
        $site = $this->currentSite($request);
        $copy = $this->copies->findOneByBarcode($request->request->getString('barcode'));
        $member = $members->findOneByCardNumber($request->request->getString('card'));

        if (null === $copy || null === $member) {
            $this->addFlash('error', null === $copy ? 'Code-barres inconnu.' : 'Numéro de carte inconnu.');
        } else {
            try {
                $loan = $loanService->checkout($copy, $member, $site);
                $this->addFlash('success', sprintf('Prêt enregistré : « %s » pour %s, à rendre le %s.',
                    $copy->getWork()->getTitle(), $member->getFullName(), $loan->getDueAt()->format('d/m/Y')));
            } catch (BusinessRuleException $e) {
                $this->addFlash('error', 'Prêt refusé : '.$e->getMessage());
            }
        }

        return $this->backToDesk($site);
    }

    #[Route('/retour', name: 'desk_return', methods: ['POST'])]
    public function return(Request $request, LoanService $loanService): Response
    {
        $this->assertCsrf('desk', $request);
        $site = $this->currentSite($request);
        $copy = $this->copies->findOneByBarcode($request->request->getString('barcode'));
        if (null === $copy) {
            $this->addFlash('error', 'Code-barres inconnu.');

            return $this->backToDesk($site);
        }

        try {
            $damage = DamageLevel::tryFrom($request->request->getString('damage'));
            if (null !== $damage) {
                $fines = $loanService->returnDamaged($copy, $site, $damage);
                $total = array_sum(array_map(static fn ($f): int => $f->getAmountCents(), $fines));
                $this->addFlash('warning', sprintf('Retour enregistré, exemplaire retiré du prêt (%s). Pénalités : %s MAD. À mettre de côté pour réparation.',
                    $damage->label(), number_format($total / 100, 2, ',', ' ')));
            } else {
                $result = $loanService->returnCopy($copy, $site);
                $message = sprintf('Retour de « %s ». %s', $copy->getWork()->getTitle(), $result->allocation->instruction());
                if (null !== $result->lateFine) {
                    $message .= sprintf(' Retard : pénalité de %s MAD.', number_format($result->lateFine->getAmountCents() / 100, 2, ',', ' '));
                }
                $this->addFlash('instruction', $message);
            }
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', 'Retour refusé : '.$e->getMessage());
        }

        return $this->backToDesk($site);
    }

    #[Route('/transferts/{id}/reception', name: 'desk_transfer_receive', methods: ['POST'])]
    public function receive(Transfer $transfer, Request $request, TransferService $transferService): Response
    {
        $this->assertCsrf('desk', $request);
        $site = $this->currentSite($request);
        try {
            $allocation = $transferService->receive($transfer, $site);
            $this->addFlash('instruction', sprintf('Reçu : « %s » (%s). %s',
                $transfer->getCopy()->getWork()->getTitle(), $transfer->getCopy()->getBarcode(), $allocation->instruction()));
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->backToDesk($site);
    }

    #[Route('/prets/{id}/perdu', name: 'desk_loan_lost', methods: ['POST'])]
    public function declareLost(Loan $loan, Request $request, LoanService $loanService): Response
    {
        $this->assertCsrf('desk', $request);
        try {
            $fine = $loanService->declareLost($loan);
            $this->addFlash('warning', sprintf('« %s » déclaré perdu. %s', $loan->getCopy()->getWork()->getTitle(),
                null !== $fine ? sprintf('Prix de remplacement facturé à %s : %s MAD.', $loan->getMember()->getFullName(), number_format($fine->getAmountCents() / 100, 2, ',', ' ')) : 'Aucun prix de remplacement renseigné.'));
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->backToDesk($this->currentSite($request));
    }

    #[Route('/reservations/expirer', name: 'desk_expire_reservations', methods: ['POST'])]
    public function expireReservations(Request $request, ReservationService $reservationService): Response
    {
        $this->assertCsrf('desk', $request);
        $expired = $reservationService->expireOverdue();
        $this->addFlash('success', sprintf('%d réservation(s) non retirée(s) expirée(s) ; les exemplaires sont passés au suivant de la file.', \count($expired)));

        return $this->backToDesk($this->currentSite($request));
    }

    /** Site du guichet : celui du bibliothécaire ; un administrateur peut changer de site (?site=). */
    private function currentSite(Request $request): Site
    {
        $user = $this->getUser();
        $requested = RequestNumber::positive($request->query, 'site') ?? RequestNumber::positive($request->request, 'site');
        if (null !== $requested && $this->isGranted(User::ROLE_ADMIN)) {
            $site = $this->sites->find($requested);
            if (null !== $site) {
                return $site;
            }
        }

        return ($user instanceof User ? $user->getSite() : null)
            ?? $this->sites->findOneBy([], ['id' => 'ASC'])
            ?? throw $this->createNotFoundException('Aucun site configuré.');
    }

    private function backToDesk(Site $site): Response
    {
        return $this->redirectToRoute('desk_home', $this->isGranted(User::ROLE_ADMIN) ? ['site' => $site->getId()] : []);
    }

    private function assertCsrf(string $id, Request $request): void
    {
        if (!$this->isCsrfTokenValid($id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }
}
