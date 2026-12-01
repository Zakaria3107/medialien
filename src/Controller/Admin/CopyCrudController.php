<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Copy;
use App\Enum\CopyStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

/**
 * Exemplaires. Le statut n'est pas modifiable ici : il change uniquement via les
 * opérations de guichet (prêt, retour, transfert, perte…) qui appliquent les règles.
 */
final class CopyCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Copy::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Exemplaire')
            ->setEntityLabelInPlural('Exemplaires')
            ->setSearchFields(['barcode', 'edition.work.title', 'edition.isbn']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(EnumChoices::of(CopyStatus::class)))
            ->add('homeSite')
            ->add('currentSite');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield TextField::new('barcode', 'Code-barres');
        yield AssociationField::new('edition', 'Édition')->autocomplete();
        yield AssociationField::new('homeSite', 'Site d\'origine');
        yield AssociationField::new('currentSite', 'Site actuel')->hideOnForm();
        yield ChoiceField::new('status', 'Statut')->setChoices(EnumChoices::of(CopyStatus::class))->hideOnForm();
    }
}
