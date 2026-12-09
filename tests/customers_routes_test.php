<?php

declare(strict_types=1);

use Vroum\Controllers\CustomerController;
use Vroum\Middleware\RoleMiddleware;
use Vroum\Repositories\RecordRepository;
use Vroum\Repositories\UserRepository;
use Vroum\Services\AuthService;
use Vroum\Services\AvailabilityService;
use Vroum\Services\LoginRateLimiter;
use Vroum\Services\RecordService;
use Vroum\Support\Permissions;

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');
$schema = file_get_contents(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql');
if ($schema === false) {
    throw new RuntimeException('Impossible de lire database/schema.sql.');
}
$pdo->exec($schema);

$userRepository = new UserRepository($pdo);
$hash = password_hash('strong-test-password', PASSWORD_DEFAULT);
foreach ([
    ['Gestionnaire test', 'manager@example.test', 'gestionnaire'],
    ['Visiteur test', 'visitor@example.test', 'visiteur'],
] as [$name, $email, $role]) {
    if (!$userRepository->create($name, $email, $hash)) {
        throw new RuntimeException('Impossible de créer un utilisateur de test.');
    }
    $statement = $pdo->prepare('UPDATE "user" SET role = :role WHERE email = :email');
    $statement->execute([':role' => $role, ':email' => $email]);
}
$manager = $userRepository->findByEmail('manager@example.test');
$visitor = $userRepository->findByEmail('visitor@example.test');
if ($manager === null || $visitor === null) {
    throw new RuntimeException('Les utilisateurs de test ne sont pas disponibles.');
}
$authService = new AuthService($userRepository, new LoginRateLimiter($pdo));
\Flight::router()->clear();
require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'routes.php';

$routes = \Flight::router()->getRoutes();
$routeFor = static function (string $method, string $path) use ($routes): \flight\net\Route {
    foreach ($routes as $route) {
        if (in_array($method, $route->methods, true) && $route->matchUrl($path)) {
            return $route;
        }
    }
    throw new RuntimeException('Route manquante : ' . $method . ' ' . $path);
};
$routePermissions = [
    ['GET', '/clients', 'customers.view'],
    ['GET', '/clients/1', 'customers.view'],
    ['GET', '/clients/new', 'customers.create'],
    ['POST', '/clients', 'customers.create'],
    ['GET', '/clients/1/edit', 'customers.modify'],
    ['POST', '/clients/1', 'customers.modify'],
    ['POST', '/clients/1/delete', 'customers.delete'],
];
$permissionProperty = new ReflectionProperty(RoleMiddleware::class, 'permission');
foreach ($routePermissions as [$method, $path, $permission]) {
    $route = $routeFor($method, $path);
    $roleMiddleware = null;
    foreach ($route->middleware as $middleware) {
        if ($middleware instanceof RoleMiddleware) {
            $roleMiddleware = $middleware;
            break;
        }
    }
    if ($roleMiddleware === null) {
        throw new RuntimeException('La route ne vérifie pas les permissions : ' . $method . ' ' . $path);
    }
    if ($permissionProperty->getValue($roleMiddleware) !== $permission) {
        throw new RuntimeException('Permission incorrecte pour ' . $method . ' ' . $path);
    }

    $_SESSION['current_user'] = $visitor;
    ob_start();
    $roleMiddleware->before([]);
    $visitorResponse = (string) ob_get_clean();
    if (
        Permissions::allows('visiteur', $permission)
        || \Flight::response()->status() !== 403
        || !str_contains($visitorResponse, 'Accès refusé')
    ) {
        throw new RuntimeException('Le visiteur accède à une route client : ' . $method . ' ' . $path);
    }

    \Flight::response()->status(200);
    $_SESSION['current_user'] = $manager;
    $roleMiddleware->before([]);
    if (!Permissions::allows('gestionnaire', $permission)) {
        throw new RuntimeException('Le gestionnaire est refusé pour ' . $permission);
    }
}

$recordService = new RecordService(new RecordRepository($pdo), new AvailabilityService($pdo));
$customerId = $recordService->create('customers', [
    'name' => 'Client test',
    'email' => 'client@example.test',
    'phone' => '',
    'address' => '',
], $manager);
if (!$recordService->update('customers', $customerId, [
    'name' => 'Client modifié',
    'email' => 'client@example.test',
    'phone' => '0102030405',
    'address' => 'Adresse test',
], $manager)) {
    throw new RuntimeException('Le gestionnaire ne peut pas modifier un client.');
}
$customer = $recordService->find('customers', $customerId, $manager);
if (($customer['name'] ?? null) !== 'Client modifié') {
    throw new RuntimeException('La modification du client n’a pas été enregistrée.');
}
if (!$recordService->softDelete('customers', $customerId, $manager)) {
    throw new RuntimeException('Le gestionnaire ne peut pas supprimer un client.');
}
if ($recordService->find('customers', $customerId, $manager) !== null) {
    throw new RuntimeException('Le client supprimé reste visible.');
}

$_SESSION['current_user'] = $manager;
$customerController = new CustomerController($recordService);
ob_start();
$customerController->show('999');
$notFound = (string) ob_get_clean();
if (\Flight::response()->status() !== 404 || !str_contains($notFound, 'Page introuvable')) {
    throw new RuntimeException('Un identifiant client inexistant ne renvoie pas une erreur 404.');
}

ob_start();
$customerController->index();
$managerNavigation = (string) ob_get_clean();
if (!str_contains($managerNavigation, 'href="/clients">Clients</a>')) {
    throw new RuntimeException('Le lien Clients est absent pour le gestionnaire.');
}
\Flight::response()->status(200);
$_SESSION['current_user'] = $visitor;
ob_start();
$customerController->index();
$visitorNavigation = (string) ob_get_clean();
if (str_contains($visitorNavigation, 'href="/clients">Clients</a>')) {
    throw new RuntimeException('Le lien Clients est visible au visiteur.');
}

echo "Routes clients, permissions, opérations gestionnaire et 404 validés.\n";
