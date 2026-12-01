<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Entity\Work;
use App\Enum\CopyStatus;
use App\Enum\WorkType;
use App\Exception\BusinessRuleException;
use App\Repository\MemberRepository;
use App\Repository\ReservationRepository;
use App\Repository\SiteRepository;
use App\Repository\WorkRepository;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Catalogue public : recherche, fiche d'une œuvre avec disponibilité par site, réservation. */
#[Route('/catalogue')]
final class CatalogController extends AbstractController
{
    private const PER_PAGE = 20;

    public function __construct(
        private readonly WorkRepository $works,
        private readonly SiteRepository $sites,
    ) {
    }

    #[Route('', name: 'catalog_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $text = $request->query->getString('q');
        $type = WorkType::tryFrom($request->query->getString('type'));
        // Filtres vides (« Tous les types », « Les deux médiathèques ») ou invalides : ignorés.
        $siteId = RequestNumber::positive($request->query, 'site');
        $site = null !== $siteId ? $this->sites->find($siteId) : null;
        $page = RequestNumber::positive($request->query, 'page') ?? 1;

        $results = $this->works->search($text, $type, $site, $page, self::PER_PAGE);
        $works = iterator_to_array($results);

        return $this->render('catalog/index.html.twig', [
            'works' => $works,
            'total' => \count($results),
            'page' => $page,
            'pages' => max(1, (int) ceil(\count($results) / self::PER_PAGE)),
            'availability' => $this->works->availableCountsBySite($works),
            'sites' => $this->sites->findBy([], ['name' => 'ASC']),
            'types' => WorkType::cases(),
            'filters' => ['q' => $text, 'type' => $type?->value, 'site' => $site?->getId()],
        ]);
    }

    #[Route('/oeuvre/{id}', name: 'catalog_work', methods: ['GET'])]
    public function show(Work $work, MemberRepository $members, ReservationRepository $reservations): Response
    {
        // Disponibilité par site : disponibles / en stock (hors perdus, abîmés, retirés).
        $bySite = [];
        foreach ($this->sites->findBy([], ['name' => 'ASC']) as $site) {
            $bySite[$site->getId()] = ['site' => $site, 'available' => 0, 'inStock' => 0];
        }
        foreach ($work->getEditions() as $edition) {
            foreach ($edition->getCopies() as $copy) {
                $row = &$bySite[$copy->getCurrentSite()->getId()];
                if (!\in_array($copy->getStatus(), [CopyStatus::Lost, CopyStatus::Damaged, CopyStatus::Withdrawn], true)) {
                    ++$row['inStock'];
                }
                if (CopyStatus::Available === $copy->getStatus()) {
                    ++$row['available'];
                }
                unset($row);
            }
        }

        $user = $this->getUser();
        $member = $user instanceof User ? $members->findOneByUser($user) : null;

        return $this->render('catalog/show.html.twig', [
            'work' => $work,
            'bySite' => $bySite,
            'queueLength' => \count($reservations->findQueue($work)),
            'member' => $member,
            'alreadyReserved' => null !== $member && $reservations->hasActive($member, $work),
        ]);
    }

    #[Route('/oeuvre/{id}/reserver', name: 'catalog_reserve', methods: ['POST'])]
    #[IsGranted(User::ROLE_MEMBER)]
    public function reserve(Work $work, Request $request, MemberRepository $members, ReservationService $reservationService, ReservationRepository $reservations): Response
    {
        if (!$this->isCsrfTokenValid('reserve'.$work->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        /** @var User $user */
        $user = $this->getUser();
        $member = $members->findOneByUser($user) ?? throw $this->createAccessDeniedException();
        $pickupSiteId = RequestNumber::positive($request->request, 'pickup_site');
        $pickupSite = (null !== $pickupSiteId ? $this->sites->find($pickupSiteId) : null) ?? $member->getHomeSite();

        try {
            $reservation = $reservationService->reserve($work, $member, $pickupSite);
            if (null !== $reservation->getAssignedCopy()) {
                $this->addFlash('success', sprintf('Réservation enregistrée : un exemplaire part vers %s, vous serez prévenu(e) à son arrivée.', $pickupSite->getName()));
            } else {
                $this->addFlash('success', sprintf('Réservation enregistrée : vous êtes n°%d dans la file d\'attente.', $reservations->positionInQueue($reservation)));
            }
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('catalog_work', ['id' => $work->getId()]);
    }
}
