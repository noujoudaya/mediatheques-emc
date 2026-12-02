<?php

namespace App\Controller\Admin;

use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Repository\CopyRepository;
use App\Repository\EditionRepository;
use App\Repository\LoanRepository;
use App\Repository\MemberRepository;
use App\Repository\PenaltyRepository;
use App\Repository\ReservationRepository;
use App\Repository\TransferRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\ColorScheme;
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
        private readonly EditionRepository $editions,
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
            'loansPerDay' => $this->loansPerDay(),
            'loansPerMonth' => $this->loansPerMonth(),
            'mostBorrowed' => $this->mostBorrowed(),
            'welcomeName' => ucfirst(strstr((string) $this->getUser()?->getUserIdentifier(), '@', true) ?: 'bibliothécaire'),
        ]);
    }

    /** @return array{labels: list<string>, values: list<int>} les 7 derniers jours, aujourd'hui compris (0 si aucun prêt) */
    private function loansPerDay(): array
    {
        $today = $this->clock->now()->setTime(0, 0);
        $counts = $this->loans->countPerDaySince($today->modify('-6 days'));
        $chart = ['labels' => [], 'values' => []];
        for ($i = 6; $i >= 0; --$i) {
            $day = $today->modify("-$i days");
            $chart['labels'][] = $day->format('d/m');
            $chart['values'][] = $counts[$day->format('Y-m-d')] ?? 0;
        }

        return $chart;
    }

    /** @return array{labels: list<string>, values: list<int>} les 6 derniers mois, le mois en cours compris */
    private function loansPerMonth(): array
    {
        $months = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
        $firstOfMonth = $this->clock->now()->modify('first day of this month')->setTime(0, 0);
        $counts = $this->loans->countPerMonthSince($firstOfMonth->modify('-5 months'));
        $chart = ['labels' => [], 'values' => []];
        for ($i = 5; $i >= 0; --$i) {
            $month = $firstOfMonth->modify("-$i months");
            $chart['labels'][] = $months[(int) $month->format('n') - 1].' '.$month->format('Y');
            $chart['values'][] = $counts[$month->format('Y-m')] ?? 0;
        }

        return $chart;
    }

    /** @return list<array{edition: \App\Entity\Edition, loanCount: int}> */
    private function mostBorrowed(): array
    {
        $top = $this->loans->findMostBorrowedEditionIds(3);
        $editions = [];
        foreach ($this->editions->findBy(['id' => array_column($top, 'editionId')]) as $edition) {
            $editions[$edition->getId()] = $edition;
        }

        return array_map(static fn (array $row): array => ['edition' => $editions[$row['editionId']], 'loanCount' => $row['loanCount']], $top);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('📚 Médiathèques <small>back-office</small>')
            ->setLocales(['fr'])
            // Thème clair forcé : en mode sombre de l'OS, nos cartes blanches devenaient illisibles.
            ->disableDarkMode()
            ->setDefaultColorScheme(ColorScheme::LIGHT);
    }

    /** Barre latérale blanche, texte sombre, élément actif vert forêt (couleurs du site public). */
    public function configureAssets(): Assets
    {
        return parent::configureAssets()->addHtmlContentToHead(<<<'HTML'
            <style>
                html, html.ea-dark-scheme, body, body.ea-dark-scheme {
                    color-scheme: light;
                    --body-bg: #f5f1e8;
                    --text-color: #222;
                    --text-muted: #666;
                    --sidebar-bg: #fff;
                    --sidebar-border-color: #ece6d8;
                    --sidebar-logo-color: #222;
                    --sidebar-menu-color: #333;
                    --sidebar-menu-icon-color: #666;
                    --sidebar-menu-header-color: #666;
                    --sidebar-menu-hover-color: #1f4d3a;
                    --sidebar-item-hover-bg: #f2efe6;
                    --sidebar-menu-active-item-bg: #1f4d3a;
                    --sidebar-menu-active-item-color: #fff;
                    --link-color: #1f4d3a;
                    --color-primary: #1f4d3a;
                }
                body { background: #f5f1e8; color: #222; }
                .sidebar, .main-sidebar, .ea-sidebar { background: #fff; color: #222; }
                .content-header, .content-header h1, .content-title { color: #222; }
            </style>
            HTML);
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
