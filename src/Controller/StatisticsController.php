<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\WorkType;
use App\Repository\LoanRepository;
use App\Service\StatisticsService;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Statistiques du réseau : rotation, plus empruntés, jamais empruntés, retards. */
#[IsGranted(User::ROLE_LIBRARIAN)]
final class StatisticsController extends AbstractController
{
    /** Périodes proposées, en jours. */
    private const PERIODS = [30 => '30 derniers jours', 90 => '3 derniers mois', 365 => '12 derniers mois'];

    #[Route('/statistiques', name: 'stats_home', methods: ['GET'])]
    public function index(Request $request, StatisticsService $stats, LoanRepository $loans, ClockInterface $clock): Response
    {
        $days = RequestNumber::positive($request->query, 'jours') ?? 365;
        $days = \array_key_exists($days, self::PERIODS) ? $days : 365;
        $to = $clock->now();
        $from = $to->modify("-{$days} days");

        return $this->render('stats/index.html.twig', [
            'periods' => self::PERIODS,
            'days' => $days,
            'from' => $from,
            'to' => $to,
            'rotation' => $stats->rotation($from, $to),
            'types' => WorkType::cases(),
            'top' => $stats->topBorrowed($from, $to, 10),
            'never' => $stats->neverBorrowed(),
            'overdue' => $loans->findOverdue($to),
        ]);
    }
}
