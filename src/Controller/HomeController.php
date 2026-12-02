<?php

namespace App\Controller;

use App\Enum\WorkType;
use App\Repository\CopyRepository;
use App\Repository\EditionRepository;
use App\Repository\MemberRepository;
use App\Repository\SiteRepository;
use App\Repository\WorkRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(
        WorkRepository $works,
        CopyRepository $copies,
        MemberRepository $members,
        EditionRepository $editions,
    ): Response {
        $categories = [];
        foreach (WorkType::cases() as $type) {
            $categories[] = ['type' => $type, 'editions' => $editions->findShowcase($type, 4)];
        }

        return $this->render('home/index.html.twig', [
            'stats' => [
                'œuvres' => $works->count([]),
                'exemplaires' => $copies->count([]),
                'adhérents' => $members->count([]),
            ],
            'newest' => $editions->findShowcase(null, 4),
            'categories' => $categories,
        ]);
    }

    /** Fragment du pied de page (les deux sites), inclus dans base.html.twig par render(controller(...)). */
    public function footerSites(SiteRepository $sites): Response
    {
        return $this->render('home/_footer_sites.html.twig', ['sites' => $sites->findBy([], ['name' => 'ASC'])]);
    }
}
