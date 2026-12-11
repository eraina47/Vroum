<?php

declare(strict_types=1);

use Vroum\Repositories\RecordRepository;
use Vroum\Repositories\UserRepository;
use Vroum\Services\AvailabilityService;
use Vroum\Services\RecordService;

/*
 * Test de bout en bout : modification des véhicules (/produits/{id}/edit) et des réservations
 * (/commandes/{id}/edit), et décision confirmer / refuser (POST /commandes/{id}/decision).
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

// --- Base temporaire, comptes et données ---------------------------------------------------
$databaseFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_edit_' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('VROUM_DB_PATH=' . $databaseFile);
$pdo = connect_database();
$pdo->exec("INSERT OR IGNORE INTO category (name) VALUES ('Citadine')");
$categoryId = (int) $pdo->query("SELECT id FROM category WHERE name = 'Citadine'")->fetchColumn();

$users = new UserRepository($pdo);
$password = 'mot-de-passe-test-12';
$hash = password_hash($password, PASSWORD_DEFAULT);
$accounts = [
    'manager@test.example' => ['Gestionnaire Test', 'gestionnaire'],
    'alpha@test.example' => ['Client Alpha', 'utilisateur'],
];
foreach ($accounts as $email => [$name, $role]) {
    $users->create($name, $email, $hash);
    $account = $users->findByEmail($email);
    if ($account === null || !$users->updateRole((int) $account['id'], $role)) {
        throw new RuntimeException('Impossible de préparer le compte ' . $email);
    }
}
$managerUser = $users->findByEmail('manager@test.example');
$alphaUser = $users->findByEmail('alpha@test.example');

$service = new RecordService(new RecordRepository($pdo), new AvailabilityService($pdo));
$vehicle = static fn (string $plate, string $model): array => [
    'category_id' => (string) $categoryId, 'brand' => 'Toyota', 'model' => $model, 'year' => '2023',
    'seats' => '5', 'transmission' => 'manuelle', 'fuel' => 'essence', 'doors' => '5', 'luggage' => '2',
    'air_conditioning' => '1', 'price_per_day' => '5000', 'deposit_amount' => '30000',
    'status' => 'disponible', 'plate_number' => $plate, 'description' => '',
];
$car1 = $service->create('products', $vehicle('AA-001-AA', 'Yaris'), $managerUser);
$car2 = $service->create('products', $vehicle('AA-002-AA', 'Corolla'), $managerUser);
$car3 = $service->create('products', $vehicle('AA-003-AA', 'Aygo'), $managerUser);
$car4 = $service->create('products', $vehicle('AA-004-AA', 'Auris'), $managerUser);
$betaCustomer = $service->create('customers', ['name' => 'Client Beta', 'email' => '', 'phone' => '', 'address' => ''], $managerUser);

$today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
$day = static fn (int $offset): string => $today->modify(($offset >= 0 ? '+' : '') . $offset . ' days')->format('Y-m-d');
$order = static fn (array $user, ?int $customerId, int $carId, int $from, int $to): int => $service->create('orders', [
    'customer_id' => $customerId === null ? '' : (string) $customerId,
    'pickup_date' => $day($from), 'return_date' => $day($to),
    'pickup_location' => 'Agence centrale', 'return_location' => 'Agence centrale',
    'product_id' => [(string) $carId],
], $user);
$ownOrder = $order($alphaUser, null, $car1, 10, 13);          // réservation d'Alpha, 3 jours
$otherOrder = $order($managerUser, $betaCustomer, $car1, 20, 22); // réservation de Beta sur la même voiture
$refuseOrder = $order($managerUser, $betaCustomer, $car2, 30, 32);
$confirmOrder = $order($managerUser, $betaCustomer, $car3, 30, 32);
$lockedOrder = $order($managerUser, $betaCustomer, $car4, 40, 42);
$pdo->exec("UPDATE \"order\" SET status = 'terminee' WHERE id = " . $lockedOrder);

$orderRow = static fn (int $id): array => $pdo->query('SELECT * FROM "order" WHERE id = ' . $id)->fetch();
$productRow = static fn (int $id): array => $pdo->query('SELECT * FROM product WHERE id = ' . $id)->fetch();

// --- Démarrage du serveur PHP ---------------------------------------------------------------
$probe = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
if ($probe === false) {
    throw new RuntimeException('Aucun port libre : ' . $errorMessage);
}
$port = (int) substr((string) stream_socket_get_name($probe, false), strrpos((string) stream_socket_get_name($probe, false), ':') + 1);
fclose($probe);

$serverLog = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_test_server.log';
$server = proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $root . DIRECTORY_SEPARATOR . 'public', $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'index.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a']],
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
    foreach (['/produits/' . $car1 . '/edit', '/commandes/' . $ownOrder . '/edit'] as $path) {
        $response = $anonymous->request('GET', $path);
        check($response['status'] === 303 && $response['location'] === '/login', 'GET ' . $path . ' redirige vers /login');
    }
    foreach (['/produits/' . $car1, '/commandes/' . $ownOrder, '/commandes/' . $ownOrder . '/decision'] as $path) {
        $response = $anonymous->request('POST', $path, ['decision' => 'refuse']);
        check($response['status'] === 303 && $response['location'] === '/login', 'POST ' . $path . ' redirige vers /login');
    }

    // 2. Client (rôle utilisateur) -------------------------------------------------------------
    echo "\nClient : pas de droit sur les véhicules, réservation limitée à la sienne\n";
    $alpha = new Browser($baseUrl);
    $alpha->login('alpha@test.example', $password);
    $alphaToken = $alpha->csrf('/commandes/nouveau');
    $response = $alpha->request('GET', '/produits/' . $car1 . '/edit');
    check($response['status'] === 403, 'GET /produits/{id}/edit est refusé (403)');
    $response = $alpha->request('POST', '/produits/' . $car1, ['_csrf' => $alphaToken] + $vehicle('ZZ-999-ZZ', 'Piraté'));
    check($response['status'] === 403 && $productRow($car1)['model'] === 'Yaris', 'POST /produits/{id} est refusé et ne modifie rien');

    $response = $alpha->request('GET', '/commandes/' . $ownOrder . '/edit');
    check($response['status'] === 200 && str_contains($response['body'], 'value="' . $day(10) . '"'), 'GET /commandes/{id}/edit de sa réservation est prérempli');
    check(str_contains($response['body'], 'action="/commandes/' . $ownOrder . '"'), 'le formulaire poste vers /commandes/{id}');
    check(!str_contains($response['body'], 'name="status"'), 'le client ne voit pas le champ Statut');
    $response = $alpha->request('GET', '/commandes/' . $otherOrder . '/edit');
    check($response['status'] === 404, 'modifier la réservation d’un autre est impossible (404)');
    $response = $alpha->request('POST', '/commandes/' . $otherOrder, ['_csrf' => $alphaToken, 'pickup_date' => $day(21), 'return_date' => $day(23), 'pickup_location' => 'X', 'return_location' => 'X']);
    check($response['status'] === 404 && $orderRow($otherOrder)['pickup_date'] === $day(20), 'POST sur la réservation d’un autre est refusé (404) et ne modifie rien');

    $response = $alpha->request('POST', '/commandes/' . $ownOrder, [
        '_csrf' => $alphaToken, 'status' => 'confirmee', 'pickup_date' => $day(10), 'return_date' => $day(13),
        'pickup_location' => 'Aéroport', 'return_location' => 'Agence centrale',
    ]);
    check($response['status'] === 403 && $orderRow($ownOrder)['status'] === 'en_attente', 'un client ne peut pas se confirmer lui-même (403)');
    $response = $alpha->request('POST', '/commandes/' . $ownOrder, [
        '_csrf' => $alphaToken, 'pickup_date' => $day(10), 'return_date' => $day(13),
        'pickup_location' => 'Aéroport', 'return_location' => 'Agence centrale',
    ]);
    $row = $orderRow($ownOrder);
    check($response['status'] === 303 && $row['status'] === 'en_attente' && $row['pickup_location'] === 'Aéroport', 'le client modifie le lieu sans toucher au statut');

    $response = $alpha->request('GET', '/commandes');
    check(str_contains($response['body'], 'href="/commandes/' . $ownOrder . '/edit"'), 'la liste montre « Modifier » pour sa réservation en attente');
    $response = $alpha->request('GET', '/commandes/' . $ownOrder);
    check(str_contains($response['body'], 'href="/commandes/' . $ownOrder . '/edit"'), 'la fiche montre « Modifier »');

    // 3. Gestionnaire : véhicules -----------------------------------------------------------------
    echo "\nGestionnaire : modification d’un véhicule\n";
    $manager = new Browser($baseUrl);
    $manager->login('manager@test.example', $password);
    $token = $manager->csrf('/produits/new');

    $response = $manager->request('GET', '/produits');
    check(str_contains($response['body'], 'href="/produits/' . $car1 . '/edit"'), 'la liste des véhicules montre « Modifier »');
    $response = $manager->request('GET', '/produits/' . $car1);
    check(str_contains($response['body'], 'href="/produits/' . $car1 . '/edit"'), 'la fiche véhicule montre « Modifier »');
    $response = $manager->request('GET', '/produits/' . $car1 . '/edit');
    check($response['status'] === 200 && str_contains($response['body'], 'value="Yaris"') && str_contains($response['body'], 'value="5000"'), 'GET /produits/{id}/edit est prérempli');
    check(str_contains($response['body'], 'action="/produits/' . $car1 . '"'), 'le formulaire poste vers /produits/{id}');

    $invalid = ['_csrf' => $token] + $vehicle('AA-002-AA', 'Yaris GR');
    $invalid['price_per_day'] = '65.50';
    $response = $manager->request('POST', '/produits/' . $car1, $invalid);
    check($response['status'] === 422, 'une modification invalide est refusée (422)');
    check(str_contains($response['body'], 'value="Yaris GR"'), 'la saisie est conservée après l’erreur');
    check(preg_match('#id="price_per_day"[^>]*aria-invalid="true".*?id="price_per_day_error"[^>]*>\s*Saisissez un montant#s', $response['body']) === 1, 'l’erreur de prix s’affiche sous le champ prix');
    $response = $manager->request('POST', '/produits/' . $car1, ['_csrf' => $token] + $vehicle('AA-002-AA', 'Yaris GR'));
    check($response['status'] === 422 && preg_match('#id="plate_number"[^>]*aria-invalid="true".*?id="plate_number_error"[^>]*>\s*Cette plaque#s', $response['body']) === 1, 'une plaque déjà utilisée est signalée sous le champ plaque');
    check($productRow($car1)['model'] === 'Yaris' && $productRow($car1)['plate_number'] === 'AA-001-AA', 'rien n’a été enregistré après les erreurs');

    $valid = ['_csrf' => $token] + $vehicle('AA-001-AA', 'Yaris GR');
    $valid['price_per_day'] = '6550';
    $response = $manager->request('POST', '/produits/' . $car1, $valid);
    check($response['status'] === 303 && $response['location'] === '/produits/' . $car1, 'la modification valide redirige vers la fiche');
    check($productRow($car1)['model'] === 'Yaris GR' && (int) $productRow($car1)['price_per_day'] === 6550, 'le véhicule est modifié en base (prix en Ariary)');
    $response = $manager->request('GET', '/produits/' . $car1);
    check(str_contains($response['body'], 'Véhicule modifié avec succès.'), 'le message de succès est affiché');
    $response = $manager->request('POST', '/produits/' . $car1, array_merge($valid, ['_csrf' => '']));
    check($response['status'] === 400, 'un POST sans jeton CSRF valide est refusé (400)');
    foreach (['/produits/999999/edit', '/commandes/999999/edit'] as $path) {
        check($manager->request('GET', $path)['status'] === 404, 'GET ' . $path . ' renvoie 404');
    }
    $pdo->exec('UPDATE product SET price_per_day = 5000 WHERE id = ' . $car1);

    // 4. Gestionnaire : réservations --------------------------------------------------------------
    echo "\nGestionnaire : modification d’une réservation\n";
    $edit = static fn (array $changes): array => $changes + [
        '_csrf' => $token, 'status' => 'en_attente', 'pickup_date' => $day(10), 'return_date' => $day(13),
        'pickup_location' => 'Aéroport', 'return_location' => 'Agence centrale',
    ];
    $response = $manager->request('GET', '/commandes/' . $ownOrder . '/edit');
    check($response['status'] === 200 && str_contains($response['body'], 'name="status"') && str_contains($response['body'], 'value="Aéroport"'), 'le formulaire de réservation est prérempli et montre le statut au gestionnaire');
    check((int) $orderRow($ownOrder)['total_ariary'] === 15000, 'total de départ : 3 jours × 5 000 Ar');

    // 4a. conflit avec la réservation d'un autre client : rejet, aucune écriture
    $response = $manager->request('POST', '/commandes/' . $ownOrder, $edit(['pickup_date' => $day(19), 'return_date' => $day(21)]));
    check($response['status'] === 422, 'des dates en conflit avec une autre réservation sont refusées (422)');
    check(preg_match('#id="pickup_date"[^>]*aria-invalid="true".*?id="pickup_date_error"[^>]*>\s*Toyota Yaris n’est pas disponible#s', $response['body']) === 1, 'l’erreur de disponibilité s’affiche sous la date de départ');
    check(str_contains($response['body'], 'value="' . $day(19) . '"'), 'les dates saisies sont conservées');
    $row = $orderRow($ownOrder);
    check($row['pickup_date'] === $day(10) && $row['return_date'] === $day(13) && (int) $row['total_ariary'] === 15000, 'la réservation et son total n’ont pas changé (rollback)');

    // 4b. prolongation : la réservation ne se bloque pas elle-même, le total est recalculé
    $response = $manager->request('POST', '/commandes/' . $ownOrder, $edit(['return_date' => $day(15)]));
    $row = $orderRow($ownOrder);
    check($response['status'] === 303 && $response['location'] === '/commandes/' . $ownOrder, 'prolonger de 2 jours redirige vers la fiche');
    check($row['return_date'] === $day(15) && (int) $row['total_ariary'] === 25000, 'total recalculé : 5 jours × 5 000 Ar');
    $response = $manager->request('GET', '/commandes/' . $ownOrder);
    check(str_contains($response['body'], 'Réservation modifiée avec succès.') && str_contains($response['body'], '25 000 Ar'), 'la fiche affiche le message et le nouveau total');

    // 4c. validations
    $response = $manager->request('POST', '/commandes/' . $ownOrder, $edit(['pickup_date' => $day(-2), 'return_date' => $day(5)]));
    check($response['status'] === 422 && str_contains($response['body'], 'id="pickup_date_error"') && str_contains($response['body'], 'antérieure à aujourd’hui'), 'une date de départ passée est refusée sous le champ');
    $response = $manager->request('POST', '/commandes/' . $ownOrder, $edit(['return_date' => $day(10)]));
    check($response['status'] === 422 && str_contains($response['body'], 'id="return_date_error"'), 'un retour avant le départ est refusé sous le champ retour');
    $response = $manager->request('POST', '/commandes/' . $ownOrder, $edit(['pickup_location' => '   ']));
    check($response['status'] === 422 && str_contains($response['body'], 'id="pickup_location_error"'), 'un lieu vide est refusé sous le champ lieu');
    $response = $manager->request('POST', '/commandes/' . $ownOrder, $edit(['status' => 'nimporte']));
    check($response['status'] === 422 && str_contains($response['body'], 'id="status_error"'), 'un statut invalide est refusé sous le champ statut');
    check($orderRow($ownOrder)['return_date'] === $day(15), 'les validations échouées n’ont rien enregistré');

    // 4d. hors dates : pas de nouveau contrôle (véhicule passé en maintenance)
    $pdo->exec("UPDATE product SET status = 'maintenance' WHERE id = " . $car1);
    $response = $manager->request('POST', '/commandes/' . $ownOrder, $edit(['return_date' => $day(15), 'return_location' => 'Gare']));
    check($response['status'] === 303 && $orderRow($ownOrder)['return_location'] === 'Gare', 'changer seulement un lieu ne recontrôle pas la disponibilité');
    $response = $manager->request('POST', '/commandes/' . $ownOrder, $edit(['return_date' => $day(16), 'return_location' => 'Gare']));
    check($response['status'] === 422 && $orderRow($ownOrder)['return_date'] === $day(15), 'changer les dates recontrôle la disponibilité (véhicule en maintenance → refus)');
    $pdo->exec("UPDATE product SET status = 'disponible' WHERE id = " . $car1);

    // 4e. réservation terminée : dates verrouillées
    $response = $manager->request('GET', '/commandes/' . $lockedOrder . '/edit');
    check($response['status'] === 200 && str_contains($response['body'], 'ne peuvent plus être modifiés') && str_contains($response['body'], 'readonly'), 'le formulaire verrouille les dates d’une réservation terminée');
    $response = $manager->request('POST', '/commandes/' . $lockedOrder, $edit(['pickup_date' => $day(41), 'return_date' => $day(43)]));
    check($response['status'] === 422 && $orderRow($lockedOrder)['pickup_date'] === $day(40), 'modifier les dates d’une réservation terminée est refusé');
    $pdo->exec("UPDATE \"order\" SET status = 'annulee' WHERE id = " . $lockedOrder);
    $response = $alpha->request('GET', '/commandes');
    check(!str_contains($response['body'], '/commandes/' . $lockedOrder . '/edit'), 'le client ne voit pas « Modifier » sur une réservation annulée');

    // 5. Décision confirmer / refuser (annulation) --------------------------------------------------
    echo "\nPOST /commandes/{id}/decision\n";
    $response = $manager->request('GET', '/commandes/' . $refuseOrder);
    check(str_contains($response['body'], 'value="refuse"') && str_contains($response['body'], 'value="confirm"'), 'la fiche d’une réservation en attente propose Confirmer et Refuser');
    $response = $manager->request('POST', '/commandes/' . $refuseOrder . '/decision', ['decision' => 'refuse']);
    check($response['status'] === 400 && $orderRow($refuseOrder)['status'] === 'en_attente', 'sans jeton CSRF : refus (400), statut inchangé');
    $response = $manager->request('POST', '/commandes/' . $refuseOrder . '/decision', ['_csrf' => $token, 'decision' => 'nimporte']);
    check($response['status'] === 303 && $orderRow($refuseOrder)['status'] === 'en_attente', 'une décision invalide ne change rien');
    check(str_contains($manager->request('GET', '/commandes/' . $refuseOrder)['body'], 'Décision invalide.'), 'le message « Décision invalide » est affiché');

    $alphaDecision = $alpha->request('POST', '/commandes/' . $refuseOrder . '/decision', ['_csrf' => $alphaToken, 'decision' => 'refuse']);
    check($alphaDecision['status'] === 403 && $orderRow($refuseOrder)['status'] === 'en_attente', 'un client ne peut pas refuser (403), statut inchangé');

    $availability = new AvailabilityService($pdo);
    check(!$availability->isAvailable($car2, $day(30), $day(32)), 'avant : la voiture est bloquée par la réservation en attente');
    $response = $manager->request('POST', '/commandes/' . $refuseOrder . '/decision', ['_csrf' => $token, 'decision' => 'refuse']);
    check($response['status'] === 303 && $response['location'] === '/commandes/' . $refuseOrder, 'refuser redirige vers la fiche');
    check($orderRow($refuseOrder)['status'] === 'annulee', 'la réservation refusée passe à « annulee »');
    check($availability->isAvailable($car2, $day(30), $day(32)), 'après : la voiture est de nouveau disponible sur ces dates');
    $response = $manager->request('GET', '/commandes/' . $refuseOrder);
    check(str_contains($response['body'], 'Réservation refusée.') && !str_contains($response['body'], 'value="refuse"'), 'le message est affiché et les boutons de décision disparaissent');
    $response = $manager->request('POST', '/commandes/' . $refuseOrder . '/decision', ['_csrf' => $token, 'decision' => 'confirm']);
    check($response['status'] === 303 && $orderRow($refuseOrder)['status'] === 'annulee', 'on ne peut pas confirmer une réservation déjà annulée');
    check(str_contains($manager->request('GET', '/commandes/' . $refuseOrder)['body'], 'Seule une réservation en attente'), 'le message d’erreur correspondant est affiché');

    $response = $manager->request('POST', '/commandes/' . $confirmOrder . '/decision', ['_csrf' => $token, 'decision' => 'confirm']);
    check($response['status'] === 303 && $orderRow($confirmOrder)['status'] === 'confirmee', 'confirmer passe la réservation à « confirmee »');
    check(!$availability->isAvailable($car3, $day(30), $day(32)), 'la voiture reste bloquée après confirmation');
    check($manager->request('POST', '/commandes/999999/decision', ['_csrf' => $token, 'decision' => 'refuse'])['status'] === 404, 'une réservation inconnue renvoie 404');

    $historyForManager = $manager->request('GET', '/commandes/historique');
    check(
        $historyForManager['status'] === 200
            && str_contains($historyForManager['body'], $orderRow($refuseOrder)['reference'])
            && str_contains($historyForManager['body'], $orderRow($lockedOrder)['reference']),
        'l’historique gestionnaire montre les réservations annulées et terminées'
    );
    check(
        $alpha->request('GET', '/commandes/historique')['status'] === 403,
        'un client ne peut pas consulter l’historique de gestion'
    );
    $response = $alpha->request('POST', '/commandes/' . $ownOrder . '/terminer', ['_csrf' => $alphaToken]);
    check($response['status'] === 403 && $orderRow($ownOrder)['status'] === 'en_attente', 'un client ne peut pas terminer (403)');
    foreach (['confirmee', 'en_cours'] as $status) {
        $service->changeOrderStatus($ownOrder, $status, $managerUser);
    }
    $response = $manager->request('POST', '/commandes/' . $ownOrder . '/terminer', ['_csrf' => $token]);
    check(
        $response['status'] === 303
            && $orderRow($ownOrder)['status'] === 'terminee'
            && $availability->isAvailable($car1, $day(10), $day(13)),
        'le gestionnaire termine une réservation en cours et libère la voiture'
    );
    check(
        $service->find('orders', $ownOrder, $alphaUser) === null
            && str_contains(
                $manager->request('GET', '/commandes/historique')['body'],
                $orderRow($ownOrder)['reference']
            ),
        'la réservation terminée disparaît du client mais reste dans l’historique gestionnaire'
    );

    echo "\nTous les tests de modification (véhicules, réservations, décision) ont réussi.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, "\n" . $exception->getMessage() . "\n");
    $exitCode = 1;
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    unset($pdo, $users, $service);
    foreach ([$databaseFile, $databaseFile . '-wal', $databaseFile . '-shm'] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
}
exit($exitCode);
