<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Plan;
use App\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_ADMIN)]
final class PlanCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Plan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Formule')->setEntityLabelInPlural('Formules');
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('name', 'Nom');
        yield IntegerField::new('maxLoans', 'Prêts simultanés');
        yield IntegerField::new('loanDays', 'Durée de prêt (jours)');
        yield IntegerField::new('maxRenewals', 'Prolongations max');
        yield IntegerField::new('maxReservations', 'Réservations max');
        yield MoneyField::new('annualPriceCents', 'Prix annuel')->setCurrency('MAD')->setStoredAsCents();
        yield MoneyField::new('dailyFineCents', 'Amende / jour de retard')->setCurrency('MAD')->setStoredAsCents();
    }
}
