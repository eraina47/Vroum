<?php

declare(strict_types=1);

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

load_project_environment();
Session::start();

$pdo = open_database_connection();
$auditLogService = new AuditLogService($pdo);
$userRepository = new UserRepository($pdo, $auditLogService);
$authService = new AuthService($userRepository, new LoginRateLimiter($pdo));

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'routes.php';

\Flight::start();
