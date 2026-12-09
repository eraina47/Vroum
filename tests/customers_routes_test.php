<?php

declare(strict_types=1);

<<<<<<< HEAD
use Vroum\Repositories\UserRepository;

/*
 * Test de bout en bout des routes /clients.
 * Il démarre le vrai serveur PHP sur une base SQLite temporaire (VROUM_DB_PATH)
 * puis simule un navigateur : cookies de session, jeton CSRF, redirections.
 */

$root = dirname(__DIR__);
require $root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
require $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'cli_bootstrap.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('ÉCHEC : ' . $message);
    }
    echo '  ok - ' . $message . "\n";
}

final class Browser
{
    /** @var array<string, string> */
    private array $cookies = [];

    public function __construct(private readonly string $baseUrl)
    {
    }

    /** @return array{status: int, location: ?string, body: string} */
    public function request(string $method, string $path, array $data = []): array
    {
        $headers = ['Accept: text/html'];
        if ($this->cookies !== []) {
            $pairs = [];
            foreach ($this->cookies as $name => $value) {
                $pairs[] = $name . '=' . $value;
            }
            $headers[] = 'Cookie: ' . implode('; ', $pairs);
        }
        $options = [
            'method' => $method,
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 15,
        ];
        if ($method === 'POST') {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $options['content'] = http_build_query($data);
        }
        $options['header'] = implode("\r\n", $headers);

        $body = @file_get_contents($this->baseUrl . $path, false, stream_context_create(['http' => $options]));
        $responseHeaders = $http_response_header ?? [];
        if ($body === false || $responseHeaders === []) {
            throw new RuntimeException('Le serveur ne répond pas pour ' . $method . ' ' . $path);
        }

        $status = 0;
        $location = null;
        foreach ($responseHeaders as $line) {
            if (preg_match('#^HTTP/\S+ (\d{3})#', $line, $match) === 1) {
                $status = (int) $match[1];
            } elseif (stripos($line, 'Location:') === 0) {
                $location = trim(substr($line, 9));
            } elseif (stripos($line, 'Set-Cookie:') === 0) {
                $cookie = trim(substr($line, 11));
                [$pair] = explode(';', $cookie, 2);
                [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
                if ($value === '' || $value === 'deleted') {
                    unset($this->cookies[$name]);
                } else {
                    $this->cookies[$name] = $value;
                }
            }
        }

        return ['status' => $status, 'location' => $location, 'body' => $body];
    }

    public function csrf(string $path): string
    {
        $page = $this->request('GET', $path);
        if (preg_match('/name="_csrf" value="([^"]+)"/', $page['body'], $match) !== 1) {
            throw new RuntimeException('Jeton CSRF introuvable sur ' . $path);
        }

        return html_entity_decode($match[1]);
    }

    public function login(string $email, string $password): void
    {
        $token = $this->csrf('/login');
        $result = $this->request('POST', '/login', ['_csrf' => $token, 'email' => $email, 'password' => $password]);
        if ($result['status'] !== 303 || $result['location'] !== '/accueil') {
            throw new RuntimeException('Connexion impossible pour ' . $email . ' (HTTP ' . $result['status'] . ').');
        }
    }
}

// --- Base temporaire et comptes de test ---------------------------------------------------
$databaseFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_customers_' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('VROUM_DB_PATH=' . $databaseFile);
$pdo = connect_database();
$users = new UserRepository($pdo);
$password = 'mot-de-passe-test-12';
$hash = password_hash($password, PASSWORD_DEFAULT);
$accounts = [
    'manager@test.example' => ['Gestionnaire Test', 'gestionnaire'],
    'client@test.example' => ['Client Alpha', 'utilisateur'],
    'visiteur@test.example' => ['Visiteur Test', 'visiteur'],
];
foreach ($accounts as $email => [$name, $role]) {
    $users->create($name, $email, $hash);
    $account = $users->findByEmail($email);
    if ($account === null || !$users->updateRole((int) $account['id'], $role)) {
        throw new RuntimeException('Impossible de préparer le compte ' . $email);
    }
}

// --- Démarrage du serveur PHP ---------------------------------------------------------------
$probe = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
if ($probe === false) {
    throw new RuntimeException('Aucun port libre : ' . $errorMessage);
}
$port = (int) substr((string) stream_socket_get_name($probe, false), strrpos((string) stream_socket_get_name($probe, false), ':') + 1);
fclose($probe);

$server = proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $root . DIRECTORY_SEPARATOR . 'public', $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'index.php'],
    [0 => ['pipe', 'r'], 1 => ['file', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_test_server.log', 'a'], 2 => ['file', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_test_server.log', 'a']],
    $pipes,
    $root,
    array_merge(getenv(), ['VROUM_DB_PATH' => $databaseFile, 'SESSION_SECURE_COOKIE' => '0'])
);
if (!is_resource($server)) {
    throw new RuntimeException('Impossible de démarrer le serveur PHP.');
}

$exitCode = 0;
try {
    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if ($socket !== false) {
            fclose($socket);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    check($ready, 'le serveur PHP de test démarre sur le port ' . $port);
    $baseUrl = 'http://127.0.0.1:' . $port;

    // 1. Visiteur non connecté ---------------------------------------------------------------
    echo "\nVisiteur non connecté\n";
    $anonymous = new Browser($baseUrl);
    foreach (['/clients', '/clients/1', '/clients/new', '/clients/1/edit'] as $path) {
        $response = $anonymous->request('GET', $path);
        check($response['status'] === 303 && $response['location'] === '/login', 'GET ' . $path . ' redirige vers /login');
    }
    $response = $anonymous->request('POST', '/clients', ['name' => 'Pirate']);
    check($response['status'] === 303 && $response['location'] === '/login', 'POST /clients redirige vers /login');
    $response = $anonymous->request('GET', '/catalogue');
    check(!str_contains($response['body'], 'href="/clients"'), 'le menu public ne contient pas le lien Clients');

    // 2. Compte au rôle visiteur (connecté, sans droit clients) ----------------------------------
    echo "\nCompte connecté sans droit sur les clients\n";
    $visitor = new Browser($baseUrl);
    $visitor->login('visiteur@test.example', $password);
    foreach (['/clients', '/clients/1', '/clients/new', '/clients/1/edit'] as $path) {
        $response = $visitor->request('GET', $path);
        check($response['status'] === 403, 'GET ' . $path . ' est refusé (403)');
    }
    $response = $visitor->request('GET', '/catalogue');
    check(!str_contains($response['body'], 'href="/clients"'), 'le lien Clients est masqué');

    // Un refus 403 doit arrêter la requête : l'action ne doit jamais s'exécuter derrière la page.
    $visitorToken = $visitor->csrf('/catalogue');
    $managerCustomerId = (int) $pdo->query("SELECT id FROM customer WHERE email = 'manager@test.example'")->fetchColumn();
    $customersBefore = (int) $pdo->query('SELECT COUNT(*) FROM customer')->fetchColumn();
    $response = $visitor->request('POST', '/clients', ['_csrf' => $visitorToken, 'name' => 'Intrus', 'email' => '']);
    check($response['status'] === 403, 'POST /clients est refusé (403)');
    check((int) $pdo->query('SELECT COUNT(*) FROM customer')->fetchColumn() === $customersBefore, 'aucune fiche n’a été créée malgré le POST');
    $response = $visitor->request('POST', '/clients/' . $managerCustomerId, ['_csrf' => $visitorToken, 'name' => 'Piraté']);
    check($response['status'] === 403, 'POST /clients/{id} est refusé (403)');
    $response = $visitor->request('POST', '/clients/' . $managerCustomerId . '/delete', ['_csrf' => $visitorToken]);
    check($response['status'] === 403, 'POST /clients/{id}/delete est refusé (403)');
    $row = $pdo->query('SELECT name, supprime_le FROM customer WHERE id = ' . $managerCustomerId)->fetch();
    check($row['name'] === 'Gestionnaire Test' && $row['supprime_le'] === null, 'la fiche visée n’a été ni modifiée ni supprimée');
    check(substr_count($response['body'], '<!doctype html>') === 1, 'la réponse 403 ne contient qu’une seule page');

    // 3. Gestionnaire : cycle complet ------------------------------------------------------------
    echo "\nGestionnaire : liste, création, modification, suppression\n";
    $manager = new Browser($baseUrl);
    $manager->login('manager@test.example', $password);

    $response = $manager->request('GET', '/clients');
    check($response['status'] === 200 && str_contains($response['body'], 'Client Alpha'), 'GET /clients affiche la liste');
    check(str_contains($response['body'], 'href="/clients"'), 'le lien Clients est visible dans le menu');

    $token = $manager->csrf('/clients/new');
    check(true, 'GET /clients/new affiche le formulaire');

    $response = $manager->request('POST', '/clients', ['_csrf' => $token, 'name' => '', 'email' => '']);
    check($response['status'] === 422, 'un nom vide est refusé (422)');
    check(str_contains($response['body'], 'obligatoire'), 'le message d’erreur est affiché');

    $response = $manager->request('POST', '/clients', ['_csrf' => $token, 'name' => 'Garage Rakoto', 'email' => 'pas-un-email']);
    check($response['status'] === 422 && str_contains($response['body'], 'Garage Rakoto'), 'une erreur conserve la saisie');

    $response = $manager->request('POST', '/clients', ['name' => 'Sans jeton']);
    check($response['status'] === 400, 'un POST sans jeton CSRF est refusé (400)');

    $response = $manager->request('POST', '/clients', [
        '_csrf' => $token, 'name' => 'Garage Rakoto', 'email' => 'rakoto@example.test', 'phone' => '0341234567', 'address' => 'Antananarivo',
    ]);
    check($response['status'] === 303 && preg_match('#^/clients/(\d+)$#', (string) $response['location'], $match) === 1, 'la création redirige vers la fiche');
    $createdId = (int) $match[1];

    $response = $manager->request('GET', '/clients/' . $createdId);
    check($response['status'] === 200 && str_contains($response['body'], 'Garage Rakoto'), 'GET /clients/{id} affiche le détail');
    check(str_contains($response['body'], 'créé avec succès'), 'le message de succès est affiché');

    $owner = $pdo->query('SELECT user_id FROM customer WHERE id = ' . $createdId)->fetchColumn();
    check($owner === null, 'la fiche créée par un gestionnaire n’est pas rattachée à son compte');

    $response = $manager->request('GET', '/clients/' . $createdId . '/edit');
    check($response['status'] === 200 && str_contains($response['body'], 'value="Garage Rakoto"'), 'GET /clients/{id}/edit est prérempli');

    $response = $manager->request('POST', '/clients/' . $createdId, ['_csrf' => $token, 'name' => '', 'email' => '']);
    check($response['status'] === 422, 'une modification invalide est refusée (422)');

    $response = $manager->request('POST', '/clients/' . $createdId, [
        '_csrf' => $token, 'name' => 'Garage Rakoto SARL', 'email' => 'rakoto@example.test', 'phone' => '', 'address' => '',
    ]);
    check($response['status'] === 303 && $response['location'] === '/clients/' . $createdId, 'la modification redirige vers la fiche');
    $response = $manager->request('GET', '/clients/' . $createdId);
    check(str_contains($response['body'], 'Garage Rakoto SARL'), 'le nouveau nom est affiché');

    $response = $manager->request('GET', '/clients?q=Rakoto');
    check(str_contains($response['body'], 'Garage Rakoto SARL') && !str_contains($response['body'], 'Client Alpha'), 'la recherche filtre la liste');

    $response = $manager->request('POST', '/clients/' . $createdId . '/delete', []);
    check($response['status'] === 400, 'une suppression sans jeton CSRF est refusée (400)');

    $response = $manager->request('POST', '/clients/' . $createdId . '/delete', ['_csrf' => $token]);
    check($response['status'] === 303 && $response['location'] === '/clients', 'la suppression redirige vers la liste');
    $deletedAt = $pdo->query('SELECT supprime_le FROM customer WHERE id = ' . $createdId)->fetchColumn();
    check($deletedAt !== false && $deletedAt !== null, 'suppression logique : la ligne reste en base avec supprime_le');
    $response = $manager->request('GET', '/clients/' . $createdId);
    check($response['status'] === 404, 'la fiche supprimée renvoie 404');
    $response = $manager->request('GET', '/clients');
    check(!str_contains($response['body'], 'Garage Rakoto'), 'la fiche supprimée disparaît de la liste');

    foreach (['/clients/999999', '/clients/999999/edit', '/clients/abc'] as $path) {
        $response = $manager->request('GET', $path);
        check($response['status'] === 404, 'GET ' . $path . ' renvoie la page 404');
    }
    $response = $manager->request('POST', '/clients/999999/delete', ['_csrf' => $token]);
    check($response['status'] === 404, 'POST /clients/999999/delete renvoie 404');

    // 4. Client (rôle utilisateur) : il ne voit que sa propre fiche ---------------------------------
    echo "\nClient connecté : accès limité à sa fiche\n";
    $managerCreated = $manager->request('POST', '/clients', ['_csrf' => $token, 'name' => 'Fiche Privée', 'email' => '']);
    preg_match('#^/clients/(\d+)$#', (string) $managerCreated['location'], $privateMatch);
    $privateId = (int) ($privateMatch[1] ?? 0);
    check($privateId > 0, 'une fiche privée est créée par le gestionnaire');

    $client = new Browser($baseUrl);
    $client->login('client@test.example', $password);
    $clientToken = $client->csrf('/clients');
    $response = $client->request('GET', '/clients');
    check($response['status'] === 200 && str_contains($response['body'], 'Client Alpha'), 'le client voit sa propre fiche');
    check(!str_contains($response['body'], 'Fiche Privée') && !str_contains($response['body'], 'Gestionnaire Test'), 'le client ne voit pas les fiches des autres');

    $response = $client->request('GET', '/clients/' . $privateId);
    check($response['status'] === 404, 'changer l’identifiant dans l’adresse ne montre pas la fiche d’un autre (404)');
    $response = $client->request('GET', '/clients/' . $privateId . '/edit');
    check($response['status'] === 404, 'modifier la fiche d’un autre est impossible (404)');
    $response = $client->request('POST', '/clients/' . $privateId, ['_csrf' => $clientToken, 'name' => 'Piratée']);
    check($response['status'] === 404, 'POST de modification sur la fiche d’un autre est refusé (404)');
    $response = $client->request('POST', '/clients/' . $privateId . '/delete', ['_csrf' => $clientToken]);
    check($response['status'] === 404, 'suppression de la fiche d’un autre est refusée (404)');
    $name = $pdo->query('SELECT name FROM customer WHERE id = ' . $privateId)->fetchColumn();
    $stillThere = $pdo->query('SELECT supprime_le FROM customer WHERE id = ' . $privateId)->fetchColumn();
    check($name === 'Fiche Privée' && $stillThere === null, 'la fiche d’un autre est restée intacte en base');

    echo "\nTous les tests des routes clients ont réussi.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, "\n" . $exception->getMessage() . "\n");
    $exitCode = 1;
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    unset($pdo, $users);
    foreach ([$databaseFile, $databaseFile . '-wal', $databaseFile . '-shm'] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
}
exit($exitCode);
=======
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
>>>>>>> 660e61268d4eb875c3ab0adb65c38c9f934fe869
