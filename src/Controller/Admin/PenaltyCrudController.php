<?php

namespace App\Controller\Admin;

use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Entity\Penalty;
use App\Enum\PenaltyType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NullFilter;

#[IsGranted('ROLE_LIBRARIAN')] // défense en profondeur : l'attribut du tableau de bord ne couvre pas les pages CRUD
class PenaltyCrudController extends AbstractReadOnlyCrudController
{
    public static function getEntityFqcn(): string
    {
        return Penalty::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Pénalité')->setEntityLabelInPlural('Pénalités')
            ->setSearchFields(['member.cardNumber', 'member.lastName', 'loan.copy.barcode'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(NullFilter::new('paidAt', 'Paiement')->setChoiceLabels('Impayées', 'Payées'))
            ->add(ChoiceFilter::new('type', 'Motif')->setChoices(PenaltyType::cases()))
            ->add(EntityFilter::new('member.homeSite', 'Site de l\'adhérent'))
            ->add(DateTimeFilter::new('createdAt', 'Créée le'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('member', 'Adhérent');
        yield ChoiceField::new('type', 'Motif')->renderAsBadges(StatusBadge::selector());
        yield MoneyField::new('amountCents', 'Montant')->setCurrency('MAD')->setStoredAsCents();
        yield TextField::new('loan.copy.barcode', 'Exemplaire');
        yield DateTimeField::new('createdAt', 'Créée le');
        yield DateTimeField::new('paidAt', 'Payée le');
    }
}
