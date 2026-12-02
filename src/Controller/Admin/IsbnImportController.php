<?php

namespace App\Controller\Admin;

use App\Exception\BusinessRuleException;
use App\Service\OpenLibrary\IsbnImportService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * « Importer par ISBN » : saisie -> aperçu Open Library -> le bibliothécaire clique « Créer la fiche ».
 * Contrôleur mince : validation, appel réseau, doublons et création sont dans IsbnImportService.
 */
#[IsGranted('ROLE_LIBRARIAN')]
final class IsbnImportController extends AbstractController
{
    public function __construct(private readonly IsbnImportService $importer)
    {
    }

    #[AdminRoute(path: '/import-isbn', name: 'import_isbn', options: ['methods' => ['GET', 'POST']])]
    public function __invoke(Request $request, AdminUrlGenerator $urls): Response
    {
        $isbn = trim((string) $request->request->get('isbn', $request->query->get('isbn', '')));
        $preview = null;
        $error = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('isbn-import', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Jeton CSRF invalide.');
            }

            try {
                if ('create' === $request->request->get('action')) {
                    $edition = $this->importer->create($isbn);
                    $this->addFlash('success', \sprintf('Fiche créée : « %s » (%s).', $edition->getWork()->getTitle(),
                        $edition->getDataStatus()->label()));

                    return $this->redirect($urls->setController(EditionCrudController::class)
                        ->setAction('edit')->setEntityId($edition->getId())->generateUrl());
                }
                $preview = $this->importer->preview($isbn);
            } catch (BusinessRuleException $e) {
                $error = $e->getMessage();
            }
        }

        return $this->render('admin/isbn_import.html.twig', [
            'isbn' => $isbn,
            'preview' => $preview,
            'error' => $error,
        ]);
    }
}
