<?php

namespace App\Controller\Admin;

use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Entity\Copy;
use App\Enum\CopyStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\Clock\ClockInterface;

/**
 * Exemplaires. Le statut et le site ne se modifient pas ici : ils évoluent avec les prêts,
 * retours et transferts, via les services métier. Le back-office ne fait que les afficher.
 */
#[IsGranted('ROLE_LIBRARIAN')] // défense en profondeur : l'attribut du tableau de bord ne couvre pas les pages CRUD
class CopyCrudController extends AbstractCrudController
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Copy::class;
    }

    /** Nouvel exemplaire : disponible, acquis aujourd'hui. */
    public function createEntity(string $entityFqcn): Copy
    {
        return (new Copy())->setAcquiredAt($this->clock->now()->setTime(0, 0));
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Exemplaire')->setEntityLabelInPlural('Exemplaires')
            ->setSearchFields(['barcode', 'edition.isbn', 'edition.work.title'])
            ->setDefaultSort(['barcode' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(CopyStatus::cases()))
            ->add(EntityFilter::new('site', 'Site'))
            ->add(EntityFilter::new('edition', 'Édition'));
    }

    public function configureFields(string $pageName): iterable
    {
        $isEdit = Crud::PAGE_EDIT === $pageName;

        yield TextField::new('barcode', 'Code-barres');
        yield AssociationField::new('edition', 'Édition')->autocomplete()
            ->setFormTypeOption('disabled', $isEdit);
        yield AssociationField::new('site', 'Site')
            ->setFormTypeOption('disabled', $isEdit)
            ->setHelp($isEdit ? 'Le site change par un transfert.' : '');
        yield ChoiceField::new('status', 'Statut')->renderAsBadges(StatusBadge::selector())->hideOnForm();
        yield MoneyField::new('replacementPriceCents', 'Prix de remplacement')->setCurrency('MAD')->setStoredAsCents();
        yield DateField::new('acquiredAt', 'Acquis le');
    }
}
