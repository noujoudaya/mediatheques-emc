<?php

namespace App\Controller\Admin;

use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

#[IsGranted('ROLE_LIBRARIAN')] // défense en profondeur : l'attribut du tableau de bord ne couvre pas les pages CRUD
class ReservationCrudController extends AbstractReadOnlyCrudController
{
    public static function getEntityFqcn(): string
    {
        return Reservation::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Réservation')->setEntityLabelInPlural('Réservations')
            ->setSearchFields(['member.cardNumber', 'member.lastName', 'edition.isbn', 'edition.work.title'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(ReservationStatus::cases()))
            ->add(EntityFilter::new('pickupSite', 'Site de retrait'))
            ->add(EntityFilter::new('edition', 'Édition'))
            ->add(DateTimeFilter::new('createdAt', 'Créée le'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('member', 'Adhérent');
        yield AssociationField::new('edition', 'Édition');
        yield AssociationField::new('pickupSite', 'Retrait à');
        yield ChoiceField::new('status', 'Statut')->renderAsBadges(StatusBadge::selector());
        yield DateTimeField::new('createdAt', 'Créée le');
        yield DateTimeField::new('readyAt', 'Disponible le');
        yield DateTimeField::new('holdUntil', 'À retirer avant');
        yield TextField::new('assignedCopy.barcode', 'Exemplaire attribué');
    }
}
