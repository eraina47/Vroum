<?php

declare(strict_types=1);

use Vroum\Repositories\RecordRepository;
use Vroum\Repositories\UserRepository;
use Vroum\Services\AvailabilityService;
use Vroum\Services\RecordService;

/*
 * Tableau de bord (GET /dashboard) : accès par permission, période validée par liste blanche,
 * et surtout : les totaux affichés sont ÉGAUX à ceux de la liste des réservations filtrée
 * avec les mêmes paramètres (liens des cartes), y compris pour supprime_le (réservation ET client)
 * et pour les réservations annulées.
 */

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
require $root . '/database/cli_bootstrap.php';
require __DIR__ . '/support/route_harness.php';

// --- Base temporaire et jeu de données -----------------------------------------------------
$databaseFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_dashboard_' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('VROUM_DB_PATH=' . $databaseFile);
$pdo = connect_database();
$pdo->exec("INSERT OR IGNORE INTO category (name) VALUES ('Citadine')");
$categoryId = (int) $pdo->query("SELECT id FROM category WHERE name = 'Citadine'")->fetchColumn();

$users = new UserRepository($pdo);
$password = 'mot-de-passe-test-12';
$hash = password_hash($password, PASSWORD_DEFAULT);
foreach ([
    'manager@test.example' => ['Gestionnaire', 'gestionnaire'],
    'alpha@test.example' => ['Alpha', 'utilisateur'],
    'guest@test.example' => ['Visiteur', 'visiteur'],
    'admin@test.example' => ['Administrateur', 'administrateur'],
] as $email => [$name, $role]) {
    $users->create($name, $email, $hash);
    $account = $users->findByEmail($email);
    if ($account === null || !$users->updateRole((int) $account['id'], $role)) {
        throw new RuntimeException('Impossible de préparer le compte ' . $email);
    }
}
$manager = $users->findByEmail('manager@test.example');
$alpha = $users->findByEmail('alpha@test.example');
$admin = $users->findByEmail('admin@test.example');

$service = new RecordService(new RecordRepository($pdo), new AvailabilityService($pdo));
$makeCar = static fn (int $n): int => $service->create('products', [
    'category_id' => (string) $categoryId, 'brand' => 'Toyota', 'model' => 'Yaris ' . $n, 'year' => '2023',
    'seats' => '5', 'transmission' => 'manuelle', 'fuel' => 'essence', 'doors' => '5', 'luggage' => '2',
    'air_conditioning' => '1', 'price_per_day' => '5000', 'deposit_amount' => '30000',
    'status' => 'disponible', 'plate_number' => sprintf('AA-%03d-AA', $n), 'description' => '',
], $manager);
$customerBeta = $service->create('customers', ['name' => 'Client Beta', 'email' => '', 'phone' => '', 'address' => ''], $manager);
$customerGone = $service->create('customers', ['name' => 'Client Supprimé', 'email' => '', 'phone' => '', 'address' => ''], $manager);

$today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
$slot = 0;
/** Crée une réservation puis fixe statut, total, date de commande et suppression par SQL. */
$makeOrder = static function (
    ?int $customerId,
    array $user,
    int $daysAgo,
    string $status,
    int $totalCents,
    bool $deleted = false
) use ($service, $makeCar, $pdo, $today, &$slot): array {
    $slot++;
    $pickup = $today->modify('+' . (100 + $slot * 5) . ' days');
    $id = $service->create('orders', [
        'customer_id' => $customerId === null ? '' : (string) $customerId,
        'pickup_date' => $pickup->format('Y-m-d'),
        'return_date' => $pickup->modify('+2 days')->format('Y-m-d'),
        'pickup_location' => 'Agence centrale', 'return_location' => 'Agence centrale',
        'product_id' => [(string) $makeCar($slot)],
    ], $user);
    $orderedAt = $today->modify('-' . $daysAgo . ' days')->setTime(10, 30)->format('Y-m-d\TH:i:s.000\Z');
    $statement = $pdo->prepare(
        'UPDATE "order" SET status = :status, total_ariary = :total, ordered_at = :ordered_at,
                supprime_le = :deleted WHERE id = :id'
    );
    $statement->execute([
        ':status' => $status, ':total' => $totalCents, ':ordered_at' => $orderedAt,
        ':deleted' => $deleted ? '2026-01-01T00:00:00Z' : null, ':id' => $id,
    ]);
    $reference = (string) $pdo->query('SELECT reference FROM "order" WHERE id = ' . $id)->fetchColumn();

    return ['id' => $id, 'reference' => $reference, 'total' => $totalCents, 'status' => $status];
};

$orders = [
    'today_confirmed' => $makeOrder($customerBeta, $manager, 0, 'confirmee', 10000),
    'today_pending' => $makeOrder($customerBeta, $manager, 0, 'en_attente', 5000),
    'today_cancelled' => $makeOrder($customerBeta, $manager, 0, 'annulee', 7000),
    'today_deleted' => $makeOrder($customerBeta, $manager, 0, 'confirmee', 9000, true),
    'd3_confirmed' => $makeOrder($customerBeta, $manager, 3, 'terminee', 20000),
    'd3_pending' => $makeOrder($customerBeta, $manager, 3, 'en_attente', 3000),
    'd3_cancelled' => $makeOrder($customerBeta, $manager, 3, 'annulee', 11000),
    'd10_confirmed' => $makeOrder($customerBeta, $manager, 10, 'confirmee', 40000),
    'd10_pending' => $makeOrder($customerBeta, $manager, 10, 'en_attente', 1500),
    'd40_done' => $makeOrder($customerBeta, $manager, 40, 'terminee', 80000),
    'today_alpha' => $makeOrder(null, $alpha, 0, 'confirmee', 2500),
    'd3_alpha_pending' => $makeOrder(null, $alpha, 3, 'en_attente', 1200),
    'today_gone_customer' => $makeOrder($customerGone, $manager, 0, 'confirmee', 6000),
];
$pdo->exec('UPDATE customer SET supprime_le = \'2026-01-01T00:00:00Z\' WHERE id = ' . $customerGone);

/**
 * Totaux « liste » : parcourt TOUTES les pages de la liste des réservations avec les filtres
 * extraits de l'URL d'une carte du tableau de bord.
 *
 * @return array{count: int, total: int, references: list<string>}
 */
$listTotals = static function (string $href, array $user) use ($service): array {
    $query = [];
    parse_str((string) parse_url($href, PHP_URL_QUERY), $query);
    $count = 0;
    $total = 0;
    $references = [];
    for ($page = 1; $page <= 20; $page++) {
        $rows = $service->list('orders', $query + ['page' => (string) $page], $user);
        foreach ($rows as $row) {
            $count++;
            $total += (int) $row['total_ariary'];
            $references[] = (string) $row['reference'];
        }
        if (count($rows) < 25) {
            break;
        }
    }

    return ['count' => $count, 'total' => $total, 'references' => $references];
};

$metric = static function (string $html, string $name): array {
    $pattern = '#<a class="card[^"]*" href="([^"]+)"\s+data-metric="' . $name . '">.*?data-value="(\d+)"#s';
    if (preg_match($pattern, $html, $match) !== 1) {
        throw new RuntimeException('Indicateur introuvable : ' . $name);
    }

    return ['href' => html_entity_decode($match[1]), 'value' => (int) $match[2]];
};

[$server, $baseUrl] = start_test_server($root, $databaseFile);
try {
    // 1. Accès -----------------------------------------------------------------------------
    echo "\nAccès\n";
    $anonymous = new Browser($baseUrl);
    $result = $anonymous->request('GET', '/dashboard');
    check($result['status'] === 303 && $result['location'] === '/login', 'un visiteur non connecté est renvoyé vers /login');

    $guest = new Browser($baseUrl);
    $guest->login('guest@test.example', $password);
    check($guest->request('GET', '/dashboard')['status'] === 403, 'le rôle visiteur (sans view_dashboard) reçoit 403');

    $client = new Browser($baseUrl);
    $client->login('alpha@test.example', $password);
    check($client->request('GET', '/dashboard')['status'] === 403, 'le rôle utilisateur (côté client) reçoit 403');
    check($client->request('GET', '/dashboard?periode=30j')['status'] === 403, 'le rôle utilisateur reçoit 403 quelle que soit la période');
    check(!str_contains($client->request('GET', '/accueil')['body'], 'href="/dashboard"'), 'le menu client n’affiche pas « Tableau de bord »');

    $managerBrowser = new Browser($baseUrl);
    $managerBrowser->login('manager@test.example', $password);
    $adminBrowser = new Browser($baseUrl);
    $adminBrowser->login('admin@test.example', $password);
    check($adminBrowser->request('GET', '/dashboard')['status'] === 200, 'l’administrateur accède à /dashboard');
    $page = $managerBrowser->request('GET', '/dashboard');
    check($page['status'] === 200 && str_contains($page['body'], 'Tableau de bord'), 'le gestionnaire accède à /dashboard');
    check(str_contains($page['body'], 'href="/dashboard">Tableau de bord</a>'), 'le menu contient le lien « Tableau de bord »');
    check(substr_count($page['body'], 'data-metric=') === 3, 'exactement 3 indicateurs sont affichés');

    // 2. Période : liste blanche -----------------------------------------------------------
    echo "\nPériode\n";
    check(str_contains($page['body'], 'data-period="7j"') && str_contains($page['body'], '7 derniers jours'), 'période par défaut : 7 jours, affichée');
    foreach (['30j' => '30 derniers jours', 'mois' => 'Mois en cours'] as $key => $label) {
        $body = $managerBrowser->request('GET', '/dashboard?periode=' . $key)['body'];
        check(str_contains($body, 'data-period="' . $key . '"') && str_contains($body, $label), 'période « ' . $label . ' » acceptée et affichée');
    }
    foreach (['1=1', '90j', '7j;DROP TABLE "order"', '', 'JOUR', '../etc'] as $bad) {
        $result = $managerBrowser->request('GET', '/dashboard?periode=' . rawurlencode($bad));
        check(
            $result['status'] === 200 && str_contains($result['body'], 'data-period="7j"'),
            'valeur hors liste blanche « ' . $bad . ' » : retour à 7 jours, sans erreur'
        );
    }
    $arrayInput = $managerBrowser->request('GET', '/dashboard?periode[]=30j');
    check($arrayInput['status'] === 200 && str_contains($arrayInput['body'], 'data-period="7j"'), 'un tableau à la place de la période est ignoré');

    // 3. Valeurs attendues (jeu de données connu) ------------------------------------------
    echo "\nValeurs attendues (gestionnaire, 7 jours)\n";
    $body = $managerBrowser->request('GET', '/dashboard?periode=7j')['body'];
    // Aujourd'hui, hors annulées, hors supprimées, hors client supprimé : 10000 + 5000 + 2500.
    check($metric($body, 'today')['value'] === 3, 'réservations du jour = 3 (annulée, supprimée et client supprimé exclus)');
    // 7 jours, hors annulées : 10000 + 5000 + 20000 + 3000 + 2500 + 1200.
    check($metric($body, 'revenue')['value'] === 41700, 'chiffre d’affaires 7 jours = 41 700 Ar (annulées et supprimées exclues)');
    check($metric($body, 'pending')['value'] === 3, 'en attente (7 jours) = 3');
    $body30 = $managerBrowser->request('GET', '/dashboard?periode=30j')['body'];
    check($metric($body30, 'revenue')['value'] === 41700 + 40000 + 1500, 'chiffre d’affaires 30 jours = 83 200 Ar (la réservation à 40 jours est exclue)');
    check($metric($body30, 'pending')['value'] === 4, 'en attente (30 jours) = 4');

    // 4. Égalité tableau de bord / liste, pour chaque période et chaque rôle ----------------
    echo "\nÉgalité avec la liste des réservations\n";
    foreach ([
        ['gestionnaire', $managerBrowser, $manager],
        ['administrateur', $adminBrowser, $admin],
    ] as [$who, $browser, $user]) {
        foreach (['7j', '30j', 'mois'] as $key) {
            $html = $browser->request('GET', '/dashboard?periode=' . $key)['body'];

            $today = $metric($html, 'today');
            $list = $listTotals($today['href'], $user);
            check($today['value'] === $list['count'], "$who / $key : « réservations du jour » ({$today['value']}) = lignes de la liste ({$list['count']})");

            $revenue = $metric($html, 'revenue');
            $list = $listTotals($revenue['href'], $user);
            check($revenue['value'] === $list['total'], "$who / $key : chiffre d’affaires ({$revenue['value']}) = somme des totaux de la liste ({$list['total']})");

            $pending = $metric($html, 'pending');
            $list = $listTotals($pending['href'], $user);
            check($pending['value'] === $list['count'], "$who / $key : « en attente » ({$pending['value']}) = lignes de la liste ({$list['count']})");
        }
    }

    // 5. La liste filtrée (HTTP) applique la même règle supprime_le / annulées -------------
    echo "\nListe filtrée (HTTP)\n";
    $html = $managerBrowser->request('GET', '/dashboard?periode=7j')['body'];
    $revenueList = $managerBrowser->request('GET', $metric($html, 'revenue')['href']);
    check($revenueList['status'] === 200, 'le lien du chiffre d’affaires ouvre la liste (200)');
    check(str_contains($revenueList['body'], $orders['d3_confirmed']['reference']), 'la liste du CA contient une réservation valide');
    check(!str_contains($revenueList['body'], $orders['today_cancelled']['reference']), 'la liste du CA exclut les réservations annulées');
    check(!str_contains($revenueList['body'], $orders['today_deleted']['reference']), 'la liste du CA exclut les réservations supprimées (supprime_le)');
    check(!str_contains($revenueList['body'], $orders['today_gone_customer']['reference']), 'la liste du CA exclut les réservations d’un client supprimé');
    check(!str_contains($revenueList['body'], $orders['d10_confirmed']['reference']), 'la liste du CA 7 jours exclut une réservation plus ancienne');
    check(str_contains($revenueList['body'], 'data-active-filters'), 'la liste rappelle les filtres actifs');
    $pendingList = $managerBrowser->request('GET', $metric($html, 'pending')['href']);
    check(
        str_contains($pendingList['body'], $orders['d3_pending']['reference'])
        && !str_contains($pendingList['body'], $orders['d3_confirmed']['reference']),
        'la liste « en attente » ne contient que des réservations en attente'
    );
    $unfiltered = $managerBrowser->request('GET', '/commandes?periode=1%3D1&exclure_annulees=oui');
    check(
        $unfiltered['status'] === 200 && str_contains($unfiltered['body'], $orders['today_cancelled']['reference']),
        'valeurs de filtre invalides dans la liste : ignorées (aucun filtre appliqué, pas d’erreur)'
    );

    echo "\nTableau de bord : tous les tests sont passés.\n";
} finally {
    proc_terminate($server);
    proc_close($server);
    @unlink($databaseFile);
}
