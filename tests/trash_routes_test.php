<?php

declare(strict_types=1);

use Vroum\Repositories\RecordRepository;
use Vroum\Repositories\UserRepository;
use Vroum\Services\AvailabilityService;
use Vroum\Services\RecordService;

/*
 * Test de bout en bout de la corbeille : suppression logique, restauration, purge réservée à
 * l'administrateur et refus propre quand des données liées existent (clés RESTRICT).
 * Il démarre le vrai serveur PHP sur une base SQLite temporaire (VROUM_DB_PATH).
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

// --- Base temporaire, comptes et données de test ---------------------------------------------
$databaseFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_trash_' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('VROUM_DB_PATH=' . $databaseFile);
$pdo = connect_database();
$users = new UserRepository($pdo);
$password = 'mot-de-passe-test-12';
$hash = password_hash($password, PASSWORD_DEFAULT);
$accounts = [
    'admin@test.example' => ['Administrateur Test', 'administrateur'],
    'manager@test.example' => ['Gestionnaire Test', 'gestionnaire'],
    'visiteur@test.example' => ['Visiteur Test', 'visiteur'],
];
foreach ($accounts as $email => [$name, $role]) {
    $users->create($name, $email, $hash);
    $account = $users->findByEmail($email);
    if ($account === null || !$users->updateRole((int) $account['id'], $role)) {
        throw new RuntimeException('Impossible de préparer le compte ' . $email);
    }
}
$adminUser = $users->findByEmail('admin@test.example');
$service = new RecordService(new RecordRepository($pdo), new AvailabilityService($pdo));

function makeCustomer(RecordService $service, array $actor, string $name): int
{
    return $service->create('customers', ['name' => $name, 'email' => '', 'phone' => '', 'address' => ''], $actor);
}

function makeVehicle(RecordService $service, array $actor, string $plate, string $model): int
{
    return $service->create('products', [
        'category_id' => '1', 'brand' => 'Toyota', 'model' => $model, 'year' => '2023', 'seats' => '5',
        'transmission' => 'manuelle', 'fuel' => 'essence', 'doors' => '5', 'luggage' => '2',
        'air_conditioning' => '1', 'price_per_day' => '8999', 'deposit_amount' => '30000',
        'status' => 'disponible', 'plate_number' => $plate, 'description' => '',
    ], $actor);
}

function makeOrder(RecordService $service, array $actor, int $customerId, int $vehicleId): int
{
    $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));

    return $service->create('orders', [
        'customer_id' => (string) $customerId,
        'pickup_date' => $today->modify('+10 days')->format('Y-m-d'),
        'return_date' => $today->modify('+13 days')->format('Y-m-d'),
        'pickup_location' => 'Agence centrale',
        'return_location' => 'Agence centrale',
        'product_id' => [(string) $vehicleId],
    ], $actor);
}

function deletedAt(PDO $pdo, string $table, int $id): ?string
{
    $value = $pdo->query('SELECT supprime_le FROM ' . $table . ' WHERE id = ' . $id)->fetchColumn();

    return $value === false ? 'ABSENT' : ($value === null ? null : (string) $value);
}

// Données « libres » (sans lien) : cycle suppression logique / restauration.
$freeCustomer = makeCustomer($service, $adminUser, 'Client Libre');
$freeVehicle = makeVehicle($service, $adminUser, 'TR-001-AA', 'Yaris Libre');
$freeOrderCustomer = makeCustomer($service, $adminUser, 'Client Pour Reservation Libre');
$freeOrderVehicle = makeVehicle($service, $adminUser, 'TR-002-AA', 'Corolla Libre');
$freeOrder = makeOrder($service, $adminUser, $freeOrderCustomer, $freeOrderVehicle);
// Données « liées » : un client et un véhicule référencés par une réservation.
$linkedCustomer = makeCustomer($service, $adminUser, 'Client Lie');
$linkedVehicle = makeVehicle($service, $adminUser, 'TR-003-AA', 'Hilux Lie');
$linkedOrder = makeOrder($service, $adminUser, $linkedCustomer, $linkedVehicle);
// Élément vivant, jamais mis à la corbeille.
$liveCustomer = makeCustomer($service, $adminUser, 'Client Vivant');

// --- Démarrage du serveur PHP ----------------------------------------------------------------
$probe = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
if ($probe === false) {
    throw new RuntimeException('Aucun port libre : ' . $errorMessage);
}
$port = (int) substr((string) stream_socket_get_name($probe, false), strrpos((string) stream_socket_get_name($probe, false), ':') + 1);
fclose($probe);

$logFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_test_server.log';
$server = proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $root . DIRECTORY_SEPARATOR . 'public', $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'index.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']],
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

    $manager = new Browser($baseUrl);
    $manager->login('manager@test.example', $password);
    $admin = new Browser($baseUrl);
    $admin->login('admin@test.example', $password);
    $visitor = new Browser($baseUrl);
    $visitor->login('visiteur@test.example', $password);
    $anonymous = new Browser($baseUrl);

    // 1. Accès à la corbeille et lien de menu -----------------------------------------------
    echo "\nAccès et menu\n";
    $response = $anonymous->request('GET', '/corbeille');
    check($response['status'] === 303 && $response['location'] === '/login', 'GET /corbeille redirige un anonyme vers /login');
    $response = $visitor->request('GET', '/corbeille');
    check($response['status'] === 403, 'GET /corbeille est refusé (403) sans permission manage_trash');
    check(!str_contains($visitor->request('GET', '/catalogue')['body'], 'href="/corbeille"'), 'le lien Corbeille est masqué pour le visiteur');
    check(str_contains($manager->request('GET', '/accueil')['body'], 'href="/corbeille"'), 'le lien Corbeille est visible pour le gestionnaire');
    check(str_contains($admin->request('GET', '/accueil')['body'], 'href="/corbeille"'), 'le lien Corbeille est visible pour l’administrateur');
    $response = $manager->request('GET', '/corbeille');
    check($response['status'] === 200 && str_contains($response['body'], 'La corbeille est vide'), 'la corbeille du gestionnaire s’affiche, vide au départ');

    // 2. Suppression logique ----------------------------------------------------------------
    echo "\nSuppression logique\n";
    $token = $manager->csrf('/accueil');
    $response = $manager->request('POST', '/clients/' . $freeCustomer . '/delete', []);
    check($response['status'] === 400, 'POST /clients/{id}/delete sans jeton CSRF est refusé (400)');
    check(deletedAt($pdo, 'customer', $freeCustomer) === null, 'le client n’a pas été supprimé sans jeton CSRF');
    $deletions = [
        ['/clients/' . $freeCustomer . '/delete', 'customer', $freeCustomer, 'Client Libre'],
        ['/produits/' . $freeVehicle . '/delete', 'product', $freeVehicle, 'Yaris Libre'],
        ['/commandes/' . $freeOrder . '/delete', 'order', $freeOrder, null],
    ];
    foreach ($deletions as [$path, $table, $id, $label]) {
        $response = $manager->request('POST', $path, ['_csrf' => $token]);
        check($response['status'] === 303, 'POST ' . $path . ' redirige (303)');
        $stamp = deletedAt($pdo, $table === 'order' ? '"order"' : $table, $id);
        check($stamp !== null && $stamp !== 'ABSENT', $table . ' #' . $id . ' : supprime_le est renseigné (suppression logique)');
    }
    check(deletedAt($pdo, 'customer', $freeCustomer) !== 'ABSENT', 'la ligne client existe toujours en base');
    $list = $manager->request('GET', '/clients')['body'];
    check(!str_contains($list, 'Client Libre') && str_contains($list, 'Client Lie'), 'le client supprimé disparaît de la liste, les autres restent');
    $trash = $manager->request('GET', '/corbeille')['body'];
    check(str_contains($trash, 'Client Libre') && str_contains($trash, 'Yaris Libre'), 'GET /corbeille liste le client et le véhicule supprimés');
    check(str_contains($trash, '/clients/' . $freeCustomer . '/restore'), 'la corbeille propose la restauration');
    check(!str_contains($trash, '/purge'), 'le gestionnaire ne voit aucun bouton de suppression définitive');

    // 3. Restauration -----------------------------------------------------------------------
    echo "\nRestauration\n";
    $response = $visitor->request('POST', '/clients/' . $freeCustomer . '/restore', ['_csrf' => $visitor->csrf('/catalogue')]);
    check($response['status'] === 403, 'POST /clients/{id}/restore est refusé (403) au visiteur');
    $restorations = [
        ['/clients/' . $freeCustomer . '/restore', 'customer', $freeCustomer],
        ['/produits/' . $freeVehicle . '/restore', 'product', $freeVehicle],
    ];
    foreach ($restorations as [$path, $table, $id]) {
        $response = $manager->request('POST', $path, ['_csrf' => $token]);
        check($response['status'] === 303 && $response['location'] === '/corbeille', 'POST ' . $path . ' redirige vers /corbeille');
        check(deletedAt($pdo, $table, $id) === null, $table . ' #' . $id . ' : supprime_le est remis à NULL');
    }
    check(str_contains($manager->request('GET', '/clients')['body'], 'Client Libre'), 'le client restauré réapparaît dans la liste');
    $response = $manager->request('POST', '/clients/' . $liveCustomer . '/restore', ['_csrf' => $token]);
    check($response['status'] === 404, 'restaurer un élément qui n’est pas dans la corbeille donne 404');
    // La réservation (client vivant) se restaure aussi.
    $response = $manager->request('POST', '/commandes/' . $freeOrder . '/restore', ['_csrf' => $token]);
    check($response['status'] === 303 && deletedAt($pdo, '"order"', $freeOrder) === null, 'la réservation est restaurée');

    // 4. Purge refusée pour un gestionnaire -------------------------------------------------
    echo "\nPurge refusée au gestionnaire\n";
    $manager->request('POST', '/clients/' . $freeCustomer . '/delete', ['_csrf' => $token]);
    $purge = ['_csrf' => $token, 'confirm_irreversible' => '1', 'confirmation' => 'SUPPRIMER'];
    $response = $manager->request('POST', '/corbeille/clients/' . $freeCustomer . '/purge', $purge);
    check($response['status'] === 403, 'POST /corbeille/clients/{id}/purge est refusé (403) au gestionnaire');
    check(deletedAt($pdo, 'customer', $freeCustomer) !== 'ABSENT', 'la ligne n’a pas été supprimée définitivement');
    $response = $visitor->request('POST', '/corbeille/clients/' . $freeCustomer . '/purge', $purge);
    check($response['status'] === 403, 'la purge est aussi refusée (403) au visiteur');

    // 5. Purge par l'administrateur : double confirmation, corbeille uniquement ---------------
    echo "\nPurge par l’administrateur\n";
    $adminToken = $admin->csrf('/accueil');
    $adminTrash = $admin->request('GET', '/corbeille')['body'];
    check(str_contains($adminTrash, '/corbeille/clients/' . $freeCustomer . '/purge'), 'l’administrateur voit le formulaire de purge');
    $adminPurge = ['_csrf' => $adminToken, 'confirm_irreversible' => '1', 'confirmation' => 'SUPPRIMER'];

    $response = $admin->request('POST', '/corbeille/clients/' . $freeCustomer . '/purge', ['_csrf' => $adminToken]);
    check($response['status'] === 303 && deletedAt($pdo, 'customer', $freeCustomer) !== 'ABSENT', 'sans confirmation, rien n’est supprimé');
    $response = $admin->request('POST', '/corbeille/clients/' . $freeCustomer . '/purge', ['_csrf' => $adminToken, 'confirm_irreversible' => '1']);
    check(deletedAt($pdo, 'customer', $freeCustomer) !== 'ABSENT', 'case cochée sans le mot SUPPRIMER : rien n’est supprimé');
    $response = $admin->request('POST', '/corbeille/clients/' . $freeCustomer . '/purge', ['_csrf' => $adminToken, 'confirm_irreversible' => '1', 'confirmation' => 'supprimer-moi']);
    check(deletedAt($pdo, 'customer', $freeCustomer) !== 'ABSENT', 'mauvais mot de confirmation : rien n’est supprimé');
    check(str_contains($admin->request('GET', '/corbeille')['body'], 'Suppression définitive annulée'), 'un message clair explique la confirmation manquante');

    $response = $admin->request('POST', '/corbeille/clients/' . $liveCustomer . '/purge', $adminPurge);
    check($response['status'] === 303 && deletedAt($pdo, 'customer', $liveCustomer) === null, 'un élément hors corbeille ne peut pas être purgé');
    check(str_contains($admin->request('GET', '/corbeille')['body'], 'pas dans la corbeille'), 'le refus hors corbeille est expliqué');
    $response = $admin->request('POST', '/corbeille/inconnu/1/purge', $adminPurge);
    check($response['status'] === 404, 'un type inconnu donne 404');
    $response = $admin->request('POST', '/corbeille/clients/' . $freeCustomer . '/purge', ['confirm_irreversible' => '1', 'confirmation' => 'SUPPRIMER']);
    check($response['status'] === 400 && deletedAt($pdo, 'customer', $freeCustomer) !== 'ABSENT', 'sans jeton CSRF la purge est refusée (400)');

    $response = $admin->request('POST', '/corbeille/clients/' . $freeCustomer . '/purge', $adminPurge);
    check($response['status'] === 303 && $response['location'] === '/corbeille', 'purge confirmée : redirection vers /corbeille');
    check(deletedAt($pdo, 'customer', $freeCustomer) === 'ABSENT', 'le client est supprimé définitivement de la base');
    check(str_contains($admin->request('GET', '/corbeille')['body'], 'supprimé définitivement'), 'un message de succès est affiché');
    check((int) $pdo->query("SELECT COUNT(*) FROM audit_log WHERE action = 'purge' AND entity_type = 'customer' AND entity_id = " . $freeCustomer)->fetchColumn() === 1, 'la purge est tracée dans audit_log');

    // 6. Purge refusée si des données liées existent -----------------------------------------
    echo "\nPurge refusée : données liées (RESTRICT)\n";
    foreach ([['/commandes/' . $linkedOrder . '/delete'], ['/clients/' . $linkedCustomer . '/delete'], ['/produits/' . $linkedVehicle . '/delete']] as [$path]) {
        $manager->request('POST', $path, ['_csrf' => $token]);
    }
    check(deletedAt($pdo, '"order"', $linkedOrder) !== null && deletedAt($pdo, 'customer', $linkedCustomer) !== null && deletedAt($pdo, 'product', $linkedVehicle) !== null, 'réservation, client et véhicule liés sont dans la corbeille');

    $response = $admin->request('POST', '/corbeille/clients/' . $linkedCustomer . '/purge', $adminPurge);
    check($response['status'] === 303 && $response['location'] === '/corbeille', 'purge du client lié : redirection propre (pas d’erreur 500)');
    $page = $admin->request('GET', '/corbeille');
    check($page['status'] === 200 && str_contains($page['body'], 'lié à 1 réservation'), 'message clair : le client est lié à une réservation');
    check(!preg_match('/SQLSTATE|constraint|FOREIGN KEY|PDOException/i', $page['body']), 'aucune erreur SQL brute n’est affichée');
    check(deletedAt($pdo, 'customer', $linkedCustomer) !== 'ABSENT', 'le client lié est toujours en base');

    $response = $admin->request('POST', '/corbeille/produits/' . $linkedVehicle . '/purge', $adminPurge);
    $page = $admin->request('GET', '/corbeille');
    check($response['status'] === 303 && str_contains($page['body'], 'apparaît dans 1 réservation'), 'message clair : le véhicule apparaît dans une réservation');
    check(!preg_match('/SQLSTATE|constraint|FOREIGN KEY|PDOException/i', $page['body']), 'aucune erreur SQL brute pour le véhicule');
    check(deletedAt($pdo, 'product', $linkedVehicle) !== 'ABSENT', 'le véhicule lié est toujours en base');

    // Le client dans la corbeille bloque la restauration de sa réservation, avec un message clair.
    $response = $manager->request('POST', '/commandes/' . $linkedOrder . '/restore', ['_csrf' => $token]);
    $page = $manager->request('GET', '/corbeille');
    check($response['status'] === 303 && str_contains($page['body'], 'restaurez d’abord le client'), 'restaurer une réservation dont le client est en corbeille est refusé proprement');
    check(deletedAt($pdo, '"order"', $linkedOrder) !== null, 'la réservation reste dans la corbeille');

    // Une fois la réservation purgée, client et véhicule peuvent l'être à leur tour.
    $admin->request('POST', '/corbeille/commandes/' . $linkedOrder . '/purge', $adminPurge);
    check(deletedAt($pdo, '"order"', $linkedOrder) === 'ABSENT', 'la réservation est supprimée définitivement');
    check((int) $pdo->query('SELECT COUNT(*) FROM order_line WHERE order_id = ' . $linkedOrder)->fetchColumn() === 0, 'ses lignes disparaissent avec elle (CASCADE)');
    $admin->request('POST', '/corbeille/clients/' . $linkedCustomer . '/purge', $adminPurge);
    $admin->request('POST', '/corbeille/produits/' . $linkedVehicle . '/purge', $adminPurge);
    check(deletedAt($pdo, 'customer', $linkedCustomer) === 'ABSENT', 'le client n’est plus bloqué : supprimé définitivement');
    check(deletedAt($pdo, 'product', $linkedVehicle) === 'ABSENT', 'le véhicule n’est plus bloqué : supprimé définitivement');

    // 7. Règle des données liées + traçabilité ----------------------------------------------
    echo "\nRègle des données liées lors d’une restauration\n";
    $auditCount = static fn (string $action, string $type, int $id): int => (int) $pdo->query(
        "SELECT COUNT(*) FROM audit_log WHERE action = '" . $action . "' AND entity_type = '" . $type . "' AND entity_id = " . $id
    )->fetchColumn();
    $trashMessage = static function (Browser $browser, string $path) use ($token): string {
        $browser->request('POST', $path, ['_csrf' => $token]);

        return $browser->request('GET', '/corbeille')['body'];
    };
    $ruleCustomer = makeCustomer($service, $adminUser, 'Client Regle');
    $ruleVehicle = makeVehicle($service, $adminUser, 'TR-004-AA', 'Rav4 Regle');
    $ruleOrder = makeOrder($service, $adminUser, $ruleCustomer, $ruleVehicle);
    $orderReference = (string) $pdo->query('SELECT reference FROM "order" WHERE id = ' . $ruleOrder)->fetchColumn();
    foreach (['/commandes/' . $ruleOrder, '/clients/' . $ruleCustomer, '/produits/' . $ruleVehicle] as $path) {
        $manager->request('POST', $path . '/delete', ['_csrf' => $token]);
    }

    // Écran : les trois types apparaissent, avec leur date de suppression (supprime_le).
    $trash = $manager->request('GET', '/corbeille')['body'];
    check(
        str_contains($trash, 'Client Regle') && str_contains($trash, 'Rav4 Regle') && str_contains($trash, $orderReference),
        'la corbeille liste ensemble un client, un véhicule et une réservation supprimés'
    );
    foreach ([['customer', $ruleCustomer], ['product', $ruleVehicle], ['"order"', $ruleOrder]] as [$table, $id]) {
        check(str_contains($trash, (string) deletedAt($pdo, $table, $id)), 'la date de suppression de ' . trim($table, '"') . ' #' . $id . ' est affichée');
    }
    check(str_contains($trash, '>Client<') && str_contains($trash, '>Véhicule<') && str_contains($trash, '>Réservation<'), 'chaque ligne indique son type');

    // Client ET véhicule en corbeille : la réservation ne peut pas revenir.
    $page = $trashMessage($manager, '/commandes/' . $ruleOrder . '/restore');
    check(str_contains($page, 'un client et un véhicule') && str_contains($page, 'restaurez d’abord le client et le véhicule'), 'réservation refusée : le message nomme le client et le véhicule');
    check(deletedAt($pdo, '"order"', $ruleOrder) !== null && $auditCount('restored', 'order', $ruleOrder) === 0, 'la réservation reste dans la corbeille et rien n’est écrit dans le journal');

    // Véhicule restauré, client toujours en corbeille.
    $manager->request('POST', '/produits/' . $ruleVehicle . '/restore', ['_csrf' => $token]);
    check(deletedAt($pdo, 'product', $ruleVehicle) === null, 'le véhicule est restauré');
    check(deletedAt($pdo, '"order"', $ruleOrder) !== null, 'restaurer un véhicule ne restaure pas ses réservations');
    $page = $trashMessage($manager, '/commandes/' . $ruleOrder . '/restore');
    check(str_contains($page, 'restaurez d’abord le client') && !str_contains($page, 'le client et le véhicule'), 'réservation refusée tant que le client est en corbeille');

    // Client restauré : la réservation, supprimée séparément, reste dans la corbeille.
    $manager->request('POST', '/clients/' . $ruleCustomer . '/restore', ['_csrf' => $token]);
    check(deletedAt($pdo, 'customer', $ruleCustomer) === null, 'le client est restauré');
    check(deletedAt($pdo, '"order"', $ruleOrder) !== null, 'restaurer un client ne restaure pas ses réservations');
    check(str_contains($manager->request('GET', '/corbeille')['body'], $orderReference), 'la réservation est toujours listée dans la corbeille');
    $response = $manager->request('POST', '/commandes/' . $ruleOrder . '/restore', ['_csrf' => $token]);
    check($response['status'] === 303 && deletedAt($pdo, '"order"', $ruleOrder) === null, 'client et véhicule vivants : la réservation se restaure');

    // Véhicule seul en corbeille (cas non couvert avant) : refus avec message dédié.
    $manager->request('POST', '/commandes/' . $ruleOrder . '/delete', ['_csrf' => $token]);
    $manager->request('POST', '/produits/' . $ruleVehicle . '/delete', ['_csrf' => $token]);
    $page = $trashMessage($manager, '/commandes/' . $ruleOrder . '/restore');
    check(str_contains($page, 'concerne un véhicule') && str_contains($page, 'restaurez d’abord le véhicule'), 'réservation refusée quand seul son véhicule est en corbeille');
    check(deletedAt($pdo, '"order"', $ruleOrder) !== null, 'la réservation reste dans la corbeille (véhicule supprimé)');
    $manager->request('POST', '/produits/' . $ruleVehicle . '/restore', ['_csrf' => $token]);
    $manager->request('POST', '/commandes/' . $ruleOrder . '/restore', ['_csrf' => $token]);
    check(deletedAt($pdo, '"order"', $ruleOrder) === null, 'véhicule restauré d’abord : la réservation se restaure ensuite');

    // Journal : chaque restauration est tracée, avec le type singulier.
    echo "\nJournal : restauration et purge\n";
    check($auditCount('restored', 'customer', $ruleCustomer) === 1, 'restored tracé pour le client');
    check($auditCount('restored', 'product', $ruleVehicle) === 2, 'restored tracé pour le véhicule (deux restaurations)');
    check($auditCount('restored', 'order', $ruleOrder) === 2, 'restored tracé pour la réservation (deux restaurations, les refus ne comptent pas)');
    check($auditCount('soft_deleted', 'order', $ruleOrder) === 2, 'soft_deleted tracé pour la réservation');
    check((int) $pdo->query("SELECT COUNT(*) FROM audit_log WHERE action = 'restored' AND actor_id IS NOT NULL")->fetchColumn() >= 5, 'chaque ligne restored porte l’identifiant de l’acteur');

    // Purge des trois types : tracée avec le même type singulier que restored.
    foreach (['/commandes/' . $ruleOrder . '/delete', '/clients/' . $ruleCustomer . '/delete', '/produits/' . $ruleVehicle . '/delete'] as $path) {
        $manager->request('POST', $path, ['_csrf' => $token]);
    }
    $admin->request('POST', '/corbeille/commandes/' . $ruleOrder . '/purge', $adminPurge);
    $admin->request('POST', '/corbeille/clients/' . $ruleCustomer . '/purge', $adminPurge);
    $admin->request('POST', '/corbeille/produits/' . $ruleVehicle . '/purge', $adminPurge);
    check($auditCount('purge', 'order', $ruleOrder) === 1, 'purge tracée pour la réservation (type « order »)');
    check($auditCount('purge', 'customer', $ruleCustomer) === 1, 'purge tracée pour le client (type « customer »)');
    check($auditCount('purge', 'product', $ruleVehicle) === 1, 'purge tracée pour le véhicule (type « product »)');
    check((int) $pdo->query("SELECT COUNT(*) FROM audit_log WHERE action = 'purge' AND entity_type IN ('customers', 'products', 'orders') AND entity_id IN ($ruleOrder, $ruleCustomer, $ruleVehicle)")->fetchColumn() === 0, 'aucun type au pluriel dans le journal');
    $journal = $admin->request('GET', '/admin/journal?action=purge')['body'];
    check(str_contains($journal, 'Purge') && str_contains($journal, 'Réservation') && str_contains($journal, 'Véhicule'), 'l’administrateur retrouve les purges dans le journal');
    check($manager->request('GET', '/admin/journal?action=purge')['status'] === 403, 'le gestionnaire ne peut pas consulter le journal');

    echo "\nCorbeille : tous les tests sont passés.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    $exitCode = 1;
} finally {
    proc_terminate($server);
    proc_close($server);
    foreach ([$databaseFile, $databaseFile . '-wal', $databaseFile . '-shm'] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
}
exit($exitCode);
