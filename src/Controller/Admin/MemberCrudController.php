<?php

namespace App\Controller\Admin;

use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Entity\Member;
use App\Entity\User;
use App\Enum\MemberStatus;
use App\Enum\UserRole;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[IsGranted('ROLE_LIBRARIAN')] // défense en profondeur : l'attribut du tableau de bord ne couvre pas les pages CRUD
class MemberCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly ClockInterface $clock,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Member::class;
    }

    /**
     * Un nouvel adhérent reçoit son compte de connexion (ROLE_MEMBER) avec un mot de passe
     * aléatoire inconnu de tous : il ne peut pas se connecter tant qu'un mot de passe ne lui
     * a pas été attribué (voir DECISIONS.md). Abonnement d'un an à partir d'aujourd'hui.
     */
    public function createEntity(string $entityFqcn): Member
    {
        $user = (new User())->setRoles([UserRole::MEMBER->value]);
        $user->setPassword($this->passwordHasher->hashPassword($user, bin2hex(random_bytes(32))));

        return (new Member())
            ->setUser($user)
            ->setMembershipEndsAt($this->clock->now()->setTime(0, 0)->modify('+1 year'));
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Adhérent')->setEntityLabelInPlural('Adhérents')
            ->setSearchFields(['cardNumber', 'lastName', 'firstName', 'user.email'])
            ->setDefaultSort(['lastName' => 'ASC', 'firstName' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(MemberStatus::cases()))
            ->add(EntityFilter::new('homeSite', 'Site de rattachement'))
            ->add(EntityFilter::new('plan', 'Formule'))
            ->add(DateTimeFilter::new('membershipEndsAt', "Fin d'abonnement"));
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('cardNumber', 'N° de carte');
        yield TextField::new('lastName', 'Nom');
        yield TextField::new('firstName', 'Prénom');
        yield EmailField::new('user.email', 'E-mail');
        yield AssociationField::new('plan', 'Formule');
        yield AssociationField::new('homeSite', 'Site');
        yield DateField::new('membershipEndsAt', "Fin d'abonnement");
        yield ChoiceField::new('status', 'Statut')->renderAsBadges(StatusBadge::selector());
    }
}
