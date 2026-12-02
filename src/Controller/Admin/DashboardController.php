<?php

namespace App\Controller\Admin;

use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Repository\CopyRepository;
use App\Repository\LoanRepository;
use App\Repository\MemberRepository;
use App\Repository\PenaltyRepository;
use App\Repository\ReservationRepository;
use App\Repository\TransferRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Back-office (/admin). L'accès est déjà filtré par access_control (security.yaml) ;
 * #[IsGranted] le redit au plus près du code (défense en profondeur).
 */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted('ROLE_LIBRARIAN')]
class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly CopyRepository $copies,
        private readonly LoanRepository $loans,
        private readonly ReservationRepository $reservations,
        private readonly TransferRepository $transfers,
        private readonly PenaltyRepository $penalties,
        private readonly MemberRepository $members,
        private readonly ClockInterface $clock,
    ) {
    }

    public function index(): Response
    {
        $byStatus = $this->copies->countByStatus();

        return $this->render('admin/dashboard.html.twig', [
            'totalCopies' => array_sum($byStatus),
            'copiesByStatus' => $byStatus,
            'copyStatuses' => CopyStatus::cases(),
            'members' => $this->members->count([]),
            'openLoans' => $this->loans->countOpen(),
            'overdueLoans' => $this->loans->countOverdue($this->clock->now()),
            'activeReservations' => $this->reservations->countByStatus(ReservationStatus::WAITING) + $this->reservations->countByStatus(ReservationStatus::READY),
            'readyReservations' => $this->reservations->countByStatus(ReservationStatus::READY),
            'inTransit' => $this->transfers->countInTransit(),
            'unpaidCents' => $this->penalties->sumUnpaidCents(),
            'movements' => $this->loans->findLatestMovements(8),
            'now' => $this->clock->now(),
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('📚 Médiathèques <small>back-office</small>')
            ->setLocales(['fr']);
    }

    /** Réglages communs à tous les écrans CRUD. */
    public function configureCrud(): Crud
    {
        return Crud::new()
            ->setDateFormat('dd/MM/yyyy')
            ->setDateTimeFormat('dd/MM/yyyy HH:mm')
            ->setPaginatorPageSize(30)
            ->showEntityActionsInlined();
    }

    /** Pas de suppression physique : elle casserait l'historique (prêts, pénalités...). */
    public function configureActions(): Actions
    {
        return parent::configureActions()
            ->disable(Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-gauge');

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkTo(WorkCrudController::class, 'Œuvres', 'fa fa-book');
        yield MenuItem::linkTo(EditionCrudController::class, 'Éditions', 'fa fa-book-open');
        yield MenuItem::linkTo(CopyCrudController::class, 'Exemplaires', 'fa fa-barcode');
        yield MenuItem::linkTo(ContributorCrudController::class, 'Contributeurs', 'fa fa-user-pen');
        yield MenuItem::linkToRoute('Importer par ISBN', 'fa fa-cloud-arrow-down', 'admin_import_isbn');

        yield MenuItem::section('Adhérents');
        yield MenuItem::linkTo(MemberCrudController::class, 'Adhérents', 'fa fa-id-card');
        yield MenuItem::linkTo(MembershipPlanCrudController::class, 'Formules', 'fa fa-tags');

        yield MenuItem::section('Circulation (consultation)');
        yield MenuItem::linkTo(LoanCrudController::class, 'Prêts', 'fa fa-right-left');
        yield MenuItem::linkTo(ReservationCrudController::class, 'Réservations', 'fa fa-hourglass-half');
        yield MenuItem::linkTo(TransferCrudController::class, 'Transferts', 'fa fa-truck');
        yield MenuItem::linkTo(PenaltyCrudController::class, 'Pénalités', 'fa fa-coins');

        yield MenuItem::section('Réseau');
        yield MenuItem::linkTo(SiteCrudController::class, 'Sites', 'fa fa-building');

        yield MenuItem::section();
        yield MenuItem::linkToRoute('Site public', 'fa fa-house', 'app_home');
    }
}
