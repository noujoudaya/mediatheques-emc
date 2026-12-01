<?php

namespace App\Controller\Admin;

use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Entity\Contributor;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

#[IsGranted('ROLE_LIBRARIAN')] // défense en profondeur : l'attribut du tableau de bord ne couvre pas les pages CRUD
class ContributorCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Contributor::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Contributeur')->setEntityLabelInPlural('Contributeurs')
            ->setSearchFields(['fullName'])->setDefaultSort(['fullName' => 'ASC']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('fullName', 'Nom complet');
    }
}
