<?php

namespace App\Controller\Admin;

use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Controller\Admin\Filter\LoanStateFilter;
use App\Entity\Loan;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\Clock\ClockInterface;

#[IsGranted('ROLE_LIBRARIAN')] // défense en profondeur : l'attribut du tableau de bord ne couvre pas les pages CRUD
class LoanCrudController extends AbstractReadOnlyCrudController
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Loan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Prêt')->setEntityLabelInPlural('Prêts')
            ->setSearchFields(['member.cardNumber', 'member.lastName', 'copy.barcode', 'copy.edition.isbn', 'copy.edition.work.title'])
            ->setDefaultSort(['loanedAt' => 'DESC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(LoanStateFilter::new('returnedAt', $this->clock->now()))
            ->add(EntityFilter::new('copy.site', 'Site'))
            ->add(EntityFilter::new('member', 'Adhérent'))
            ->add(DateTimeFilter::new('dueAt', 'Échéance'))
            ->add(DateTimeFilter::new('loanedAt', 'Date du prêt'));
    }

    public function configureFields(string $pageName): iterable
    {
        $now = $this->clock->now();

        yield AssociationField::new('member', 'Adhérent');
        yield TextField::new('copy.barcode', 'Exemplaire');
        yield TextField::new('copy.edition.work.title', 'Titre');
        yield TextField::new('copy.site.name', 'Site');
        yield DateTimeField::new('loanedAt', 'Prêté le');
        yield DateTimeField::new('dueAt', 'Échéance');
        yield DateTimeField::new('returnedAt', 'Rendu le');
        yield IntegerField::new('renewalCount', 'Prolong.');
        // Colonne calculée : l'état dépend de la date du jour, transmise au gabarit.
        yield Field::new('id', 'État')->setTemplatePath('admin/field/loan_state.html.twig')
            ->setCustomOption('now', $now)->hideOnForm();
    }
}
