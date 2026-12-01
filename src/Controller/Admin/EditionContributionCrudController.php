<?php

namespace App\Controller\Admin;

use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Entity\EditionContribution;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;

/** Pas dans le menu : sert de sous-formulaire (traducteurs / illustrateurs) dans le formulaire d'une édition. */
#[IsGranted('ROLE_LIBRARIAN')] // défense en profondeur : l'attribut du tableau de bord ne couvre pas les pages CRUD
class EditionContributionCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return EditionContribution::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('contributor', 'Personne')->autocomplete();
        yield ChoiceField::new('role', 'Rôle');
        yield IntegerField::new('position', 'Ordre');
    }
}
