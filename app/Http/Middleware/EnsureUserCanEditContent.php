<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Droit « Contenu » (ou administration générale) : bibliothèque d'images hors de /admin, API REST des articles,
 * connecteur Claude. Un compte limité aux ventes n'y a pas accès.
 */
class EnsureUserCanEditContent
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->canEditContent(), 403, 'Ce compte n\'a pas le droit de modifier le contenu du site.');

        return $next($request);
    }
}
