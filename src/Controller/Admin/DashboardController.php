<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\EditionContributor;
use App\Entity\Fine;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Plan;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\Transfer;
use App\Entity\User;
use App\Entity\Work;
use App\Entity\WorkContributor;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Back-office (EasyAdmin) : gestion des objets principaux. Accès bibliothécaire et administrateur. */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted(User::ROLE_LIBRARIAN)]
final class DashboardController extends AbstractDashboardController
{
    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig');
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('MediaLien — Back-office')
            ->setLocales(['fr']);
    }

    public function configureCrud(): Crud
    {
        return Crud::new()
            ->setDateFormat('dd/MM/yyyy')
            ->setDateTimeFormat('dd/MM/yyyy HH:mm')
            ->setTimezone('Africa/Casablanca')
            ->setPaginatorPageSize(30);
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Accueil', 'fa fa-home');
        yield MenuItem::linkToUrl('Site public', 'fa fa-globe', '/');

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkToCrud('Œuvres', 'fa fa-book', Work::class);
        yield MenuItem::linkToCrud('Éditions', 'fa fa-barcode', Edition::class);
        yield MenuItem::linkToCrud('Exemplaires', 'fa fa-cubes', Copy::class);
        yield MenuItem::linkToCrud('Contributeurs', 'fa fa-user-pen', Contributor::class);
        yield MenuItem::linkToCrud('Rôles sur les œuvres', 'fa fa-link', WorkContributor::class);
        yield MenuItem::linkToCrud('Rôles sur les éditions', 'fa fa-link', EditionContributor::class);

        yield MenuItem::section('Adhérents');
        yield MenuItem::linkToCrud('Adhérents', 'fa fa-id-card', Member::class);
        yield MenuItem::linkToCrud('Formules', 'fa fa-tags', Plan::class)->setPermission(User::ROLE_ADMIN);

        yield MenuItem::section('Circulation (lecture seule)');
        yield MenuItem::linkToCrud('Prêts', 'fa fa-right-left', Loan::class);
        yield MenuItem::linkToCrud('Réservations', 'fa fa-clock', Reservation::class);
        yield MenuItem::linkToCrud('Transferts', 'fa fa-truck', Transfer::class);
        yield MenuItem::linkToCrud('Pénalités', 'fa fa-coins', Fine::class);

        yield MenuItem::section('Administration')->setPermission(User::ROLE_ADMIN);
        yield MenuItem::linkToCrud('Sites', 'fa fa-building', Site::class)->setPermission(User::ROLE_ADMIN);
        yield MenuItem::linkToCrud('Comptes', 'fa fa-users', User::class)->setPermission(User::ROLE_ADMIN);
    }
}
