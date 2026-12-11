<?php

declare(strict_types=1);

namespace Vroum\Support;

use Throwable;

final class HttpErrorResponder
{
    public static function notFound(): void
    {
        \Flight::response()->status(404);
        View::render('errors/404', ['title' => 'Page introuvable']);
    }

    public static function forbidden(): void
    {
        \Flight::response()->status(403);
        View::render('errors/403', ['title' => 'Accès refusé']);
    }

    public static function serverError(Throwable $exception): void
    {
        error_log((string) $exception);
        \Flight::response()->status(500);
        View::render('errors/500', ['title' => 'Erreur serveur']);
    }
}
