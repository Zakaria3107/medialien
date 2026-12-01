<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\User;
use App\Exception\BusinessRuleException;
use App\Repository\FineRepository;
use App\Repository\LoanRepository;
use App\Repository\MemberRepository;
use App\Repository\ReservationRepository;
use App\Security\LoanVoter;
use App\Service\FineService;
use App\Service\LoanService;
use App\Service\ReservationService;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Espace adhérent : prêts en cours, réservations, historique, pénalités. */
#[Route('/mon-espace')]
#[IsGranted(User::ROLE_MEMBER)]
final class MemberAreaController extends AbstractController
{
    public function __construct(
        private readonly MemberRepository $members,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'member_home', methods: ['GET'])]
    public function home(LoanRepository $loans, ReservationRepository $reservations, FineRepository $fines, LoanService $loanService, FineService $fineService, ReservationService $reservationService): Response
    {
        $member = $this->currentMember();
        // Statuts toujours à jour : une mise de côté dépassée n'est plus affichée « prête » (DECISIONS D20).
        $reservationService->expireOverdue();

        $openLoans = [];
        foreach ($loans->findOpenLoans($member) as $loan) {
            $openLoans[] = ['loan' => $loan, 'overdue' => $loan->isOverdueAt($this->clock->now()), 'renewalRefusal' => $loanService->renewalRefusal($loan)];
        }
        $myReservations = [];
        foreach ($reservations->findForMember($member) as $reservation) {
            if ($reservation->isActive()) {
                $myReservations[] = ['reservation' => $reservation, 'position' => $reservations->positionInQueue($reservation)];
            }
        }

        return $this->render('member/home.html.twig', [
            'member' => $member,
            'openLoans' => $openLoans,
            'reservations' => $myReservations,
            'history' => $loans->findReturnedLoans($member),
            'fines' => $fines->findForMember($member),
            'unpaidCents' => $fineService->unpaidTotalCents($member),
            'blocked' => $fineService->isBlocked($member),
            'subscriptionActive' => $member->isSubscriptionActiveAt($this->clock->now()),
        ]);
    }

    #[Route('/prets/{id}', name: 'member_loan_show', methods: ['GET'])]
    #[IsGranted(LoanVoter::VIEW, subject: 'loan')]
    public function showLoan(Loan $loan): Response
    {
        return $this->render('member/loan_show.html.twig', ['loan' => $loan]);
    }

    #[Route('/prets/{id}/prolonger', name: 'member_loan_renew', methods: ['POST'])]
    #[IsGranted(LoanVoter::RENEW, subject: 'loan')]
    public function renew(Loan $loan, Request $request, LoanService $loanService): Response
    {
        $this->assertCsrf('renew'.$loan->getId(), $request);
        try {
            $loanService->renew($loan);
            $this->addFlash('success', sprintf('« %s » prolongé jusqu\'au %s.', $loan->getCopy()->getWork()->getTitle(), $loan->getDueAt()->format('d/m/Y')));
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('member_home');
    }

    #[Route('/reservations/{id}/annuler', name: 'member_reservation_cancel', methods: ['POST'])]
    #[IsGranted(LoanVoter::CANCEL_RESERVATION, subject: 'reservation')]
    public function cancel(Reservation $reservation, Request $request, ReservationService $reservationService): Response
    {
        $this->assertCsrf('cancel'.$reservation->getId(), $request);
        try {
            $reservationService->cancel($reservation);
            $this->addFlash('success', sprintf('Réservation de « %s » annulée.', $reservation->getWork()->getTitle()));
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('member_home');
    }

    private function currentMember(): Member
    {
        $user = $this->getUser();

        return ($user instanceof User ? $this->members->findOneByUser($user) : null)
            ?? throw $this->createAccessDeniedException('Aucune fiche adhérent pour ce compte.');
    }

    private function assertCsrf(string $id, Request $request): void
    {
        if (!$this->isCsrfTokenValid($id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }
}
