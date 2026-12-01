<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Work;
use App\Enum\WorkType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

final class WorkCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Work::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Œuvre')
            ->setEntityLabelInPlural('Œuvres')
            ->setSearchFields(['title'])
            ->setDefaultSort(['title' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('type', 'Type')->setChoices(EnumChoices::of(WorkType::class)));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->onlyOnIndex();
        yield TextField::new('title', 'Titre');
        yield ChoiceField::new('type', 'Type')->setChoices(EnumChoices::of(WorkType::class));
        yield TextField::new('creatorsLabel', 'Créateurs')->hideOnForm();
        yield IntegerField::new('year', 'Année');
        yield TextField::new('originalLanguage', 'Langue originale')->setHelp('Code ISO : fr, ar, en…');
        yield TextareaField::new('summary', 'Résumé')->hideOnIndex();
        yield IntegerField::new('editions.count', 'Éditions')->onlyOnIndex();
    }
}
