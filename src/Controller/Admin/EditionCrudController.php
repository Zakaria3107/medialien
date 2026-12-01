<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Edition;
use App\Enum\EditionSource;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;

final class EditionCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Edition::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Édition')
            ->setEntityLabelInPlural('Éditions')
            ->setSearchFields(['isbn', 'publisher', 'work.title']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(BooleanFilter::new('incomplete', 'Fiche à compléter'))
            ->add('work');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield ImageField::new('coverUrl', 'Couverture')->onlyOnIndex();
        yield AssociationField::new('work', 'Œuvre')->autocomplete();
        yield TextField::new('isbn', 'ISBN-13')->setHelp('13 chiffres sans tirets. Vide pour un DVD.');
        yield TextField::new('publisher', 'Éditeur');
        yield IntegerField::new('year', 'Année');
        yield TextField::new('language', 'Langue')->hideOnIndex();
        yield IntegerField::new('pageCount', 'Pages')->hideOnIndex();
        yield IntegerField::new('durationMinutes', 'Durée (min)')->hideOnIndex();
        yield UrlField::new('coverUrl', 'URL de couverture')->onlyOnForms();
        yield MoneyField::new('replacementPriceCents', 'Prix de remplacement')->setCurrency('MAD')->setStoredAsCents();
        yield ChoiceField::new('source', 'Source')->setChoices(EnumChoices::of(EditionSource::class))->hideOnIndex();
        yield DateTimeField::new('importedAt', 'Importée le')->hideOnForm()->hideOnIndex();
        yield BooleanField::new('incomplete', 'À compléter')->renderAsSwitch(false);
        yield IntegerField::new('copies.count', 'Exemplaires')->onlyOnIndex();
    }
}
