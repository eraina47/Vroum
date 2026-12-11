<?php

declare(strict_types=1);

// Aucune trace technique ne doit atteindre le navigateur : les erreurs vont dans le journal du serveur.
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

use Vroum\Repositories\UserRepository;
use Vroum\Services\AuditLogService;
use Vroum\Services\AuthService;
use Vroum\Services\LoginRateLimiter;
use Vroum\Support\Session;

if (PHP_SAPI === 'cli-server') {
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $publicRoot = realpath(__DIR__);
    if (is_string($requestPath) && $publicRoot !== false) {
        $relativePath = ltrim(
            str_replace(['/', '\\'], DIRECTORY_SEPARATOR, rawurldecode($requestPath)),
            DIRECTORY_SEPARATOR
        );
        $requestedFile = realpath(__DIR__ . DIRECTORY_SEPARATOR . $relativePath);
        $publicRootPrefix = rtrim($publicRoot, '\\/') . DIRECTORY_SEPARATOR;
        if (
            $requestedFile !== false
            && is_file($requestedFile)
            && strtolower(pathinfo($requestedFile, PATHINFO_EXTENSION)) !== 'php'
            && str_starts_with(strtolower($requestedFile), strtolower($publicRootPrefix))
        ) {
            return false;
        }
    }
}

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'cli_bootstrap.php';

try {
    load_project_environment();
    Session::start();

    $pdo = open_database_connection();
    $auditLogService = new AuditLogService($pdo);
    $userRepository = new UserRepository($pdo, $auditLogService);
    $authService = new AuthService($userRepository, new LoginRateLimiter($pdo));

    require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'routes.php';
} catch (Throwable $exception) {
    // Panne au démarrage, avant que la gestion d'erreur de l'application existe (base injoignable,
    // fichier manquant…) : page 500 volontairement minimale, sans aucun détail technique.
    error_log((string) $exception);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Erreur serveur · Vroum</title></head><body style="font-family:sans-serif;max-width:40rem;margin:4rem auto;padding:0 1rem">'
        . '<h1>Une erreur est survenue</h1>'
        . '<p>La requête n’a pas pu être traitée. Réessayez plus tard.</p>'
        . '<p><a href="/catalogue">Retour à l’accueil</a></p></body></html>';
    exit;
}

// Les erreurs survenant pendant le traitement d'une requête passent par Flight::map('error')
// (routes.php), qui affiche la page 500 de l'application.
\Flight::start();
