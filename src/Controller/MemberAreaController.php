<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Loan;
use App\Security\LoanVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Espace adhérent (complété en phase 3). */
#[Route('/mon-espace')]
final class MemberAreaController extends AbstractController
{
    #[Route('/prets/{id}', name: 'member_loan_show', methods: ['GET'])]
    #[IsGranted(LoanVoter::VIEW, subject: 'loan')]
    public function showLoan(Loan $loan): Response
    {
        return $this->render('member/loan_show.html.twig', ['loan' => $loan]);
    }
}
