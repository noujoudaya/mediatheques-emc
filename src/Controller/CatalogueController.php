<?php

namespace App\Controller;

use App\Enum\WorkType;
use App\Repository\CopyRepository;
use App\Repository\EditionRepository;
use App\Repository\SiteRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Catalogue public : recherche, filtres, disponibilité par site. */
final class CatalogueController extends AbstractController
{
    private const PER_PAGE = 24;

    #[Route('/catalogue', name: 'app_catalogue', methods: ['GET'])]
    public function index(Request $request, EditionRepository $editions, CopyRepository $copies, SiteRepository $sites): Response
    {
        $query = $request->query->getString('q');
        $type = WorkType::tryFrom($request->query->getString('type'));
        // Les listes « Tous les types » / « Les deux sites » envoient une valeur vide (site=) : getInt() la refuserait (400).
        $siteId = (int) $request->query->getString('site');
        $site = $siteId > 0 ? $sites->find($siteId) : null;
        $page = max(1, (int) $request->query->getString('page', '1'));

        $results = $editions->searchCatalogue($query, $type, $site, $page, self::PER_PAGE);
        $items = iterator_to_array($results);

        return $this->render('catalogue/index.html.twig', [
            'editions' => $items,
            'total' => \count($results),
            'page' => $page,
            'pages' => max(1, (int) ceil(\count($results) / self::PER_PAGE)),
            'availability' => $copies->availabilityByEditionAndSite(array_map(fn ($e) => $e->getId(), $items)),
            'sites' => $sites->findBy([], ['name' => 'ASC']),
            'types' => WorkType::cases(),
            'filters' => ['q' => $query, 'type' => $type?->value, 'site' => $site?->getId()],
        ]);
    }
}
