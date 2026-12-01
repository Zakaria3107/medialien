<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Loan;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;

/** @extends ReadOnlyCrudController<Loan> */
final class LoanCrudController extends ReadOnlyCrudController
{
    public static function getEntityFqcn(): string
    {
        return Loan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Prêt')
            ->setEntityLabelInPlural('Prêts')
            ->setSearchFields(['copy.barcode', 'member.cardNumber', 'member.user.lastName', 'copy.edition.work.title'])
            ->setDefaultSort(['loanedAt' => 'DESC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('loanSite')->add('returnedAt')->add('dueAt');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('copy', 'Exemplaire');
        yield AssociationField::new('member', 'Adhérent');
        yield AssociationField::new('loanSite', 'Site du prêt');
        yield DateTimeField::new('loanedAt', 'Prêté le');
        yield DateTimeField::new('dueAt', 'À rendre le');
        yield DateTimeField::new('returnedAt', 'Rendu le');
        yield AssociationField::new('returnSite', 'Site du retour');
        yield IntegerField::new('renewCount', 'Prolongations');
    }
}
