<?php

namespace App\Controller\Admin;

use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Entity\MembershipPlan;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/** Formules : elles fixent les règles de prêt ; seul l'administrateur les modifie. */
#[IsGranted('ROLE_LIBRARIAN')] // défense en profondeur : l'attribut du tableau de bord ne couvre pas les pages CRUD
class MembershipPlanCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return MembershipPlan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Formule')->setEntityLabelInPlural('Formules')->setDefaultSort(['maxLoans' => 'ASC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->setPermission(Action::NEW, 'ROLE_ADMIN')
            ->setPermission(Action::EDIT, 'ROLE_ADMIN');
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('name', 'Nom');
        yield IntegerField::new('maxLoans', 'Prêts simultanés');
        yield IntegerField::new('loanDays', 'Durée du prêt (jours)');
        yield IntegerField::new('maxRenewals', 'Prolongations');
        yield IntegerField::new('maxReservations', 'Réservations');
        yield MoneyField::new('dailyFineCents', 'Pénalité / jour')->setCurrency('MAD')->setStoredAsCents();
        yield MoneyField::new('annualFeeCents', 'Cotisation annuelle')->setCurrency('MAD')->setStoredAsCents();
    }
}
