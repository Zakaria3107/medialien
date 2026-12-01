<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Member;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

final class MemberCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Member::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Adhérent')
            ->setEntityLabelInPlural('Adhérents')
            ->setSearchFields(['cardNumber', 'user.lastName', 'user.firstName', 'user.email'])
            ->setDefaultSort(['cardNumber' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('homeSite')->add('plan')->add('subscriptionEnd');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield TextField::new('cardNumber', 'N° de carte');
        yield AssociationField::new('user', 'Compte')->autocomplete();
        yield AssociationField::new('homeSite', 'Site');
        yield AssociationField::new('plan', 'Formule');
        yield DateField::new('subscriptionStart', 'Début d\'abonnement');
        yield DateField::new('subscriptionEnd', 'Fin d\'abonnement');
    }
}
