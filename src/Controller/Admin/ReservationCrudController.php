<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

/** @extends ReadOnlyCrudController<Reservation> */
final class ReservationCrudController extends ReadOnlyCrudController
{
    public static function getEntityFqcn(): string
    {
        return Reservation::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Réservation')
            ->setEntityLabelInPlural('Réservations')
            ->setSearchFields(['work.title', 'member.cardNumber', 'member.user.lastName'])
            ->setDefaultSort(['createdAt' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(EnumChoices::of(ReservationStatus::class)))
            ->add('pickupSite')
            ->add('work');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('work', 'Œuvre');
        yield AssociationField::new('member', 'Adhérent');
        yield AssociationField::new('pickupSite', 'Site de retrait');
        yield ChoiceField::new('status', 'Statut')->setChoices(EnumChoices::of(ReservationStatus::class));
        yield DateTimeField::new('createdAt', 'Demandée le');
        yield AssociationField::new('assignedCopy', 'Exemplaire affecté');
        yield DateTimeField::new('holdUntil', 'À retirer avant le');
        yield DateTimeField::new('closedAt', 'Clôturée le')->hideOnIndex();
    }
}
