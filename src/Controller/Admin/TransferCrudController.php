<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Transfer;
use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

/** @extends ReadOnlyCrudController<Transfer> */
final class TransferCrudController extends ReadOnlyCrudController
{
    public static function getEntityFqcn(): string
    {
        return Transfer::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Transfert')
            ->setEntityLabelInPlural('Transferts')
            ->setSearchFields(['copy.barcode', 'copy.edition.work.title'])
            ->setDefaultSort(['sentAt' => 'DESC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(EnumChoices::of(TransferStatus::class)))
            ->add('toSite');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('copy', 'Exemplaire');
        yield AssociationField::new('fromSite', 'De');
        yield AssociationField::new('toSite', 'Vers');
        yield ChoiceField::new('reason', 'Motif')->setChoices(EnumChoices::of(TransferReason::class));
        yield ChoiceField::new('status', 'Statut')->setChoices(EnumChoices::of(TransferStatus::class));
        yield DateTimeField::new('sentAt', 'Envoyé le');
        yield DateTimeField::new('receivedAt', 'Reçu le');
        yield AssociationField::new('reservation', 'Réservation servie')->hideOnIndex();
    }
}
