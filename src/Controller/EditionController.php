<?php

namespace App\Controller;

use App\Entity\Edition;
use App\Entity\User;
use App\Exception\BusinessRuleException;
use App\Repository\CopyRepository;
use App\Repository\MemberRepository;
use App\Repository\ReservationRepository;
use App\Repository\SiteRepository;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Fiche d'une édition et réservation. Le contrôleur reste mince : les règles sont dans ReservationService. */
final class EditionController extends AbstractController
{
    #[Route('/catalogue/{id}', name: 'app_edition_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Edition $edition, CopyRepository $copies, SiteRepository $sites, MemberRepository $members, ReservationRepository $reservations): Response
    {
        $user = $this->getUser();
        $member = $user instanceof User ? $members->findOneByUser($user) : null;

        return $this->render('catalogue/show.html.twig', [
            'edition' => $edition,
            'copies' => $copies->findBy(['edition' => $edition], ['site' => 'ASC', 'barcode' => 'ASC']),
            'sites' => $sites->findBy([], ['name' => 'ASC']),
            'member' => $member,
            'activeReservation' => $member ? $reservations->findActive($member, $edition) : null,
        ]);
    }

    #[Route('/catalogue/{id}/reserver', name: 'app_edition_reserve', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_MEMBER')]
    public function reserve(Edition $edition, Request $request, ReservationService $reservationService, MemberRepository $members, SiteRepository $sites): Response
    {
        if (!$this->isCsrfTokenValid('reserve-'.$edition->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        /** @var User $user */
        $user = $this->getUser();
        $member = $members->findOneByUser($user) ?? throw $this->createAccessDeniedException();
        $pickupSite = $sites->find($request->getPayload()->getInt('pickupSite')) ?? throw $this->createNotFoundException('Site inconnu.');

        try {
            $reservationService->reserve($member, $edition, $pickupSite);
            $this->addFlash('success', sprintf('Réservation enregistrée : retrait à %s. Suivez-la dans « Mon compte ».', $pickupSite->getName()));
        } catch (BusinessRuleException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_edition_show', ['id' => $edition->getId()]);
    }
}
