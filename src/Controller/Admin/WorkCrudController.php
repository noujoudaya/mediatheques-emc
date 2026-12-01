<?php

namespace App\Controller\Admin;

use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Entity\Work;
use App\Enum\WorkType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\CollectionField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

#[IsGranted('ROLE_LIBRARIAN')] // défense en profondeur : l'attribut du tableau de bord ne couvre pas les pages CRUD
class WorkCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Work::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Œuvre')->setEntityLabelInPlural('Œuvres')
            ->setSearchFields(['title', 'contributions.contributor.fullName'])
            ->setDefaultSort(['title' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('type', 'Type')->setChoices(WorkType::cases()));
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('title', 'Titre');
        yield ChoiceField::new('type', 'Type')->renderAsBadges(StatusBadge::selector());
        yield TextField::new('authorsLabel', 'Auteurs / réalisateurs')->hideOnForm();
        yield AssociationField::new('editions', 'Éditions')->onlyOnIndex();
        yield TextareaField::new('summary', 'Résumé')->hideOnIndex();
        yield CollectionField::new('contributions', 'Auteurs / réalisateurs')
            ->useEntryCrudForm(WorkContributionCrudController::class)
            ->onlyOnForms();
    }
}
