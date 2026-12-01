<?php

namespace App\Controller\Admin;

use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Entity\Transfer;
use App\Enum\TransferReason;
use App\Enum\TransferStatus;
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
class TransferCrudController extends AbstractReadOnlyCrudController
{
    public static function getEntityFqcn(): string
    {
        return Transfer::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Transfert')->setEntityLabelInPlural('Transferts')
            ->setSearchFields(['copy.barcode', 'copy.edition.work.title'])
            ->setDefaultSort(['sentAt' => 'DESC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(TransferStatus::cases()))
            ->add(ChoiceFilter::new('reason', 'Motif')->setChoices(TransferReason::cases()))
            ->add(EntityFilter::new('fromSite', 'Départ'))
            ->add(EntityFilter::new('toSite', 'Arrivée'))
            ->add(DateTimeFilter::new('sentAt', 'Envoyé le'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('copy.barcode', 'Exemplaire');
        yield TextField::new('copy.edition.work.title', 'Titre');
        yield AssociationField::new('fromSite', 'Départ');
        yield AssociationField::new('toSite', 'Arrivée');
        yield ChoiceField::new('reason', 'Motif')->renderAsBadges(StatusBadge::selector());
        yield ChoiceField::new('status', 'Statut')->renderAsBadges(StatusBadge::selector());
        yield DateTimeField::new('sentAt', 'Envoyé le');
        yield DateTimeField::new('receivedAt', 'Reçu le');
        yield TextField::new('reservation.member', 'Pour l\'adhérent')->hideOnIndex();
    }
}
