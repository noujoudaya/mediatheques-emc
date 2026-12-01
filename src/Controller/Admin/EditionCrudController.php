<?php

namespace App\Controller\Admin;

use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Entity\Edition;
use App\Enum\EditionDataStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\CollectionField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

#[IsGranted('ROLE_LIBRARIAN')] // défense en profondeur : l'attribut du tableau de bord ne couvre pas les pages CRUD
class EditionCrudController extends AbstractCrudController
{
    private const LANGUAGES = ['Français' => 'fr', 'Arabe' => 'ar', 'Anglais' => 'en', 'Espagnol' => 'es', 'Portugais' => 'pt', 'Allemand' => 'de', 'Italien' => 'it', 'Japonais' => 'ja'];

    public static function getEntityFqcn(): string
    {
        return Edition::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Édition')->setEntityLabelInPlural('Éditions')
            ->setSearchFields(['isbn', 'publisher', 'work.title'])
            ->setDefaultSort(['work.title' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('dataStatus', 'Qualité de la notice')->setChoices(EditionDataStatus::cases()))
            ->add(ChoiceFilter::new('language', 'Langue')->setChoices(self::LANGUAGES))
            ->add(EntityFilter::new('work', 'Œuvre'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('coverUrl', 'Couverture')->setTemplatePath('admin/field/cover.html.twig')->hideOnForm();
        yield AssociationField::new('work', 'Œuvre')->autocomplete();
        yield TextField::new('isbn', 'ISBN')->setHelp('ISBN-13, chiffres uniquement. Vide pour un DVD.');
        yield TextField::new('publisher', 'Éditeur');
        yield IntegerField::new('year', 'Année')->setThousandsSeparator('');
        yield ChoiceField::new('language', 'Langue')->setChoices(self::LANGUAGES);
        yield ChoiceField::new('dataStatus', 'Notice')->renderAsBadges(StatusBadge::selector());
        yield AssociationField::new('copies', 'Exemplaires')->onlyOnIndex();
        yield UrlField::new('coverUrl', 'URL de la couverture')->onlyOnForms();
        yield TextField::new('olid', 'Identifiant Open Library')->hideOnIndex();
        yield CollectionField::new('contributions', 'Traducteurs / illustrateurs')
            ->useEntryCrudForm(EditionContributionCrudController::class)
            ->onlyOnForms();
    }
}
