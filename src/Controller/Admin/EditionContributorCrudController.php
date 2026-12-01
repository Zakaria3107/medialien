<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\EditionContributor;
use App\Enum\EditionRole;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;

/** Traducteur, illustrateur, préfacier : propres à une édition. */
final class EditionContributorCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return EditionContributor::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Rôle sur une édition')
            ->setEntityLabelInPlural('Rôles sur les éditions')
            ->setSearchFields(['edition.work.title', 'contributor.fullName']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('edition', 'Édition')->autocomplete();
        yield AssociationField::new('contributor', 'Contributeur')->autocomplete();
        yield ChoiceField::new('role', 'Rôle')->setChoices(EnumChoices::of(EditionRole::class));
        yield IntegerField::new('position', 'Ordre');
    }
}
