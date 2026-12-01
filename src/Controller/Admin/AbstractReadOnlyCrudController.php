<?php

namespace App\Controller\Admin;

use Symfony\Component\Security\Http\Attribute\IsGranted;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;

/**
 * Circulation (prêts, réservations, transferts, pénalités) : consultation seule.
 * Ces données ne changent qu'au travers des services métier, qui appliquent les règles
 * dans une transaction (DECISIONS.md) ; le back-office ne doit pas pouvoir les contourner.
 */
#[IsGranted('ROLE_LIBRARIAN')] // défense en profondeur : l'attribut du tableau de bord ne couvre pas les pages CRUD
abstract class AbstractReadOnlyCrudController extends AbstractCrudController
{
    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }
}
