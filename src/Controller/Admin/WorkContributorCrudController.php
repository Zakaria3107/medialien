<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\WorkContributor;
use App\Enum\WorkRole;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;

/** Qui a créé l'œuvre, avec quel rôle et dans quel ordre (auteurs multiples, BD scénariste + dessinateur). */
final class WorkContributorCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return WorkContributor::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Rôle sur une œuvre')
            ->setEntityLabelInPlural('Rôles sur les œuvres')
            ->setSearchFields(['work.title', 'contributor.fullName']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('work', 'Œuvre')->autocomplete();
        yield AssociationField::new('contributor', 'Contributeur')->autocomplete();
        yield ChoiceField::new('role', 'Rôle')->setChoices(EnumChoices::of(WorkRole::class));
        yield IntegerField::new('position', 'Ordre');
    }
}
