<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Fine;
use App\Enum\FineStatus;
use App\Enum\FineType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

/** @extends ReadOnlyCrudController<Fine> */
final class FineCrudController extends ReadOnlyCrudController
{
    public static function getEntityFqcn(): string
    {
        return Fine::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Pénalité')
            ->setEntityLabelInPlural('Pénalités')
            ->setSearchFields(['member.cardNumber', 'member.user.lastName'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(EnumChoices::of(FineStatus::class)))
            ->add(ChoiceFilter::new('type', 'Type')->setChoices(EnumChoices::of(FineType::class)));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('member', 'Adhérent');
        yield ChoiceField::new('type', 'Type')->setChoices(EnumChoices::of(FineType::class));
        yield MoneyField::new('amountCents', 'Montant')->setCurrency('MAD')->setStoredAsCents();
        yield ChoiceField::new('status', 'Statut')->setChoices(EnumChoices::of(FineStatus::class));
        yield DateTimeField::new('createdAt', 'Créée le');
        yield AssociationField::new('loan', 'Prêt')->hideOnIndex();
    }
}
