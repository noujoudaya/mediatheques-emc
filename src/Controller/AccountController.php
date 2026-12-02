<?php

namespace App\Controller;

use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\User;
use App\Exception\BusinessRuleException;
use App\Repository\LoanRepository;
use App\Repository\MemberRepository;
use App\Repository\PenaltyRepository;
use App\Repository\ReservationRepository;
use App\Service\LoanService;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Espace adhérent : prêts, réservations, historique, pénalités. Les actions passent par les services. */
#[Route('/mon-compte')]
#[IsGranted('ROLE_MEMBER')]
final class AccountController extends AbstractController
{
    public function __construct(private readonly MemberRepository $members)
    {
    }

    #[Route('', name: 'app_account', methods: ['GET'])]
    public function index(LoanRepository $loans, ReservationRepository $reservations, PenaltyRepository $penalties, ClockInterface $clock): Response
    {
        $member = $this->currentMember();
        $active = $reservations->findActiveByMember($member);
        $unpaid = $penalties->findUnpaidByMember($member);

        return $this->render('account/index.html.twig', [
            'member' => $member,
            'now' => $clock->now(),
            'loans' => $loans->findOpenByMember($member),
            'reservations' => $active,
            'positions' => array_combine(array_map(fn (Reservation $r) => $r->getId(), $active), array_map(fn (Reservation $r) => $reservations->queuePosition($r), $active)),
            'history' => $loans->findReturnedByMember($member),
            'penalties' => $unpaid,
            'unpaidCents' => array_sum(array_map(fn ($p) => $p->getAmountCents(), $unpaid)),
        ]);
    }

    #[Route('/prets/{id}/prolonger', name: 'app_account_renew', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function renew(Loan $loan, Request $request, LoanService $loanService): Response
    {
        $this->assertOwnedAndTokenValid($loan->getMember(), 'renew-'.$loan->getId(), $request);
        try {
            $loanService->renew($loan);
            $this->addFlash('success', sprintf('« %s » est prolongé jusqu\'au %s.', $loan->getCopy()->getEdition()->getWork()->getTitle(), $loan->getDueAt()->format('d/m/Y')));
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_account');
    }

    #[Route('/reservations/{id}/annuler', name: 'app_account_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(Reservation $reservation, Request $request, ReservationService $reservationService): Response
    {
        $this->assertOwnedAndTokenValid($reservation->getMember(), 'cancel-'.$reservation->getId(), $request);
        try {
            $reservationService->cancel($reservation);
            $this->addFlash('success', 'Réservation annulée.');
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_account');
    }

    private function currentMember(): Member
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->members->findOneByUser($user) ?? throw $this->createAccessDeniedException("Ce compte n'est pas un compte adhérent.");
    }

    /** Un adhérent n'agit que sur SES prêts et réservations (404 pour ne pas révéler les autres). */
    private function assertOwnedAndTokenValid(Member $owner, string $tokenId, Request $request): void
    {
        if ($owner !== $this->currentMember()) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid($tokenId, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }
}
