<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Authorization\AccessDeniedHandlerInterface;
use Twig\Environment;

/**
 * Utilisateur connecté sans les droits suffisants : page 403 en français, dans tous les
 * environnements (les gabarits d'erreur personnalisés de Symfony ne servent qu'en prod).
 * Un visiteur non connecté, lui, est redirigé vers la page de connexion.
 */
final class AccessDeniedHandler implements AccessDeniedHandlerInterface
{
    public function __construct(private readonly Environment $twig)
    {
    }

    public function handle(Request $request, AccessDeniedException $accessDeniedException): ?Response
    {
        return new Response($this->twig->render('security/403.html.twig'), Response::HTTP_FORBIDDEN);
    }
}
