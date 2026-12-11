<?php

declare(strict_types=1);

use Vroum\Repositories\RecordRepository;
use Vroum\Repositories\UserRepository;
use Vroum\Services\AvailabilityService;
use Vroum\Services\RecordService;

/*
 * Alertes du tableau de bord (GET /dashboard) :
 *  - « Stock bas » : moins de N voitures disponibles dans une catégorie (GROUP BY category_id) ;
 *  - « Réservation en retard » : return_date dépassée et statut en_cours.
 * Exigences vérifiées : visibles gestionnaire et administrateur seulement, icône ET texte,
 * lien vers la liste déjà filtrée, et surtout : nombre affiché = nombre de lignes de la liste liée.
 */

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
require $root . '/database/cli_bootstrap.php';
require __DIR__ . '/support/route_harness.php';

// --- Base temporaire et jeu de données -----------------------------------------------------
$databaseFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_alerts_' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('VROUM_DB_PATH=' . $databaseFile);
$pdo = connect_database();
foreach (['Citadine', 'Berline', 'SUV', '4x4', 'Minibus'] as $name) {
    $pdo->exec("INSERT OR IGNORE INTO category (name) VALUES ('" . $name . "')");
}
$categoryId = static fn (string $name): int => (int) $pdo->query("SELECT id FROM category WHERE name = '" . $name . "'")->fetchColumn();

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
$admin = $users->findByEmail('admin@test.example');
$service = new RecordService(new RecordRepository($pdo), new AvailabilityService($pdo));

$plate = 0;
$makeCar = static function (string $category, string $status = 'disponible', bool $deleted = false) use ($service, $categoryId, $manager, $pdo, &$plate): int {
    $plate++;
    $id = $service->create('products', [
        'category_id' => (string) $categoryId($category), 'brand' => 'Toyota', 'model' => 'Modele ' . $plate, 'year' => '2023',
        'seats' => '5', 'transmission' => 'manuelle', 'fuel' => 'essence', 'doors' => '5', 'luggage' => '2',
        'air_conditioning' => '1', 'price_per_day' => '5000', 'deposit_amount' => '30000',
        'status' => $status, 'plate_number' => sprintf('AL-%03d-AA', $plate), 'description' => '',
    ], $manager);
    if ($deleted) {
        $pdo->exec("UPDATE product SET supprime_le = '2026-01-01T00:00:00Z' WHERE id = " . $id);
    }

    return $id;
};

// Stock par catégorie (seuil N = 2, « moins de N » est strict).
for ($i = 0; $i < 3; $i++) { $makeCar('Citadine'); }          // 3 disponibles : pas d'alerte
$makeCar('Berline'); $makeCar('Berline');                     // 2 disponibles : pas d'alerte (2 n'est pas < 2)
$makeCar('SUV');                                              // 1 disponible : alerte
$makeCar('SUV', 'maintenance');                               // ne compte pas
$makeCar('SUV', 'hors_service');                              // ne compte pas
$makeCar('SUV', 'disponible', true);                          // supprimée : ne compte pas
$makeCar('4x4', 'maintenance');                               // 0 disponible : alerte
// Minibus : aucune voiture proposée, donc aucune alerte.

$customer = $service->create('customers', ['name' => 'Client Alerte', 'email' => '', 'phone' => '', 'address' => ''], $manager);
$customerGone = $service->create('customers', ['name' => 'Client Supprimé', 'email' => '', 'phone' => '', 'address' => ''], $manager);
$today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
$slot = 0;
/** Crée une réservation, puis fixe statut, date de retour et suppression par SQL (jeu de données connu). */
$makeOrder = static function (int $customerId, string $status, int $returnDaysFromToday, bool $deleted = false) use ($service, $makeCar, $manager, $pdo, $today, &$slot): array {
    $slot++;
    $pickup = $today->modify('+' . (100 + $slot * 5) . ' days');
    $id = $service->create('orders', [
        'customer_id' => (string) $customerId,
        'pickup_date' => $pickup->format('Y-m-d'), 'return_date' => $pickup->modify('+2 days')->format('Y-m-d'),
        'pickup_location' => 'Agence centrale', 'return_location' => 'Agence centrale',
        'product_id' => [(string) $makeCar('Citadine')],
    ], $manager);
    $return = $today->modify(($returnDaysFromToday >= 0 ? '+' : '') . $returnDaysFromToday . ' days');
    $statement = $pdo->prepare(
        'UPDATE "order" SET status = :status, pickup_date = :pickup, return_date = :return, supprime_le = :deleted WHERE id = :id'
    );
    $statement->execute([
        ':status' => $status, ':pickup' => $return->modify('-3 days')->format('Y-m-d'), ':return' => $return->format('Y-m-d'),
        ':deleted' => $deleted ? '2026-01-01T00:00:00Z' : null, ':id' => $id,
    ]);

    return ['id' => $id, 'reference' => (string) $pdo->query('SELECT reference FROM "order" WHERE id = ' . $id)->fetchColumn()];
};
$late = [
    'hier' => $makeOrder($customer, 'en_cours', -1),
    'il_y_a_10_jours' => $makeOrder($customer, 'en_cours', -10),
];
$notLate = [
    'retour_aujourdhui' => $makeOrder($customer, 'en_cours', 0),        // pas encore dépassée
    'retour_futur' => $makeOrder($customer, 'en_cours', 5),
    'terminee' => $makeOrder($customer, 'terminee', -4),                // rendue
    'annulee' => $makeOrder($customer, 'annulee', -4),
    'confirmee_non_partie' => $makeOrder($customer, 'confirmee', -4),   // jamais récupérée : pas « en cours »
    'supprimee' => $makeOrder($customer, 'en_cours', -3, true),         // dans la corbeille
    'client_supprime' => $makeOrder($customerGone, 'en_cours', -3),
];
$pdo->exec('UPDATE customer SET supprime_le = \'2026-01-01T00:00:00Z\' WHERE id = ' . $customerGone);

/** Lignes d'une liste HTTP : toutes les pages, en comptant les <tr> du tbody. */
$httpRowCount = static function (Browser $browser, string $href): int {
    $count = 0;
    for ($page = 1; $page <= 20; $page++) {
        $url = $href . (str_contains($href, '?') ? '&' : '?') . 'page=' . $page;
        $response = $browser->request('GET', $url);
        if ($response['status'] !== 200) {
            throw new RuntimeException('Liste inaccessible : ' . $url . ' (HTTP ' . $response['status'] . ')');
        }
        $body = $response['body'];
        $start = strpos($body, '<tbody>');
        $rows = $start === false ? 0 : substr_count(substr($body, $start, (int) strpos($body, '</tbody>') - $start), '<tr>');
        $count += $rows;
        if ($rows < 25) {
            break;
        }
    }

    return $count;
};

/** Alertes extraites de la page : [{type, href, count, category?, html}]. */
$alerts = static function (string $html): array {
    preg_match_all('#<a class="alert[^"]*" href="([^"]+)"\s+data-alert="([a-z_]+)"(?:\s+data-category="(\d+)")?\s+data-count="(\d+)">(.*?)</a>#s', $html, $matches, PREG_SET_ORDER);
    $found = [];
    foreach ($matches as $match) {
        $found[] = [
            'href' => html_entity_decode($match[1]), 'type' => $match[2],
            'category' => $match[3] === '' ? null : (int) $match[3], 'count' => (int) $match[4], 'html' => $match[5],
        ];
    }

    return $found;
};

[$server, $baseUrl] = start_test_server($root, $databaseFile);
try {
    // 1. Visibilité : gestionnaire et administrateur seulement ----------------------------
    echo "\nVisibilité\n";
    $anonymous = new Browser($baseUrl);
    $result = $anonymous->request('GET', '/dashboard');
    check($result['status'] === 303 && $result['location'] === '/login', 'anonyme : redirigé vers /login, aucune alerte');
    $guest = new Browser($baseUrl);
    $guest->login('guest@test.example', $password);
    $result = $guest->request('GET', '/dashboard');
    check($result['status'] === 403 && !str_contains($result['body'], 'data-alert'), 'visiteur : 403, aucune alerte dans la réponse');
    $client = new Browser($baseUrl);
    $client->login('alpha@test.example', $password);
    $result = $client->request('GET', '/dashboard');
    check($result['status'] === 403 && !str_contains($result['body'], 'data-alert'), 'utilisateur (client) : 403, aucune alerte dans la réponse');
    $managerBrowser = new Browser($baseUrl);
    $managerBrowser->login('manager@test.example', $password);
    $adminBrowser = new Browser($baseUrl);
    $adminBrowser->login('admin@test.example', $password);
    foreach (['gestionnaire' => $managerBrowser, 'administrateur' => $adminBrowser] as $who => $browser) {
        $page = $browser->request('GET', '/dashboard');
        check($page['status'] === 200 && str_contains($page['body'], 'data-alerts'), $who . ' : la section « Alertes » est affichée');
        check(substr_count($page['body'], 'data-metric=') === 3, $who . ' : les 3 indicateurs existants sont inchangés');
    }

    // 2. Contenu : seuil, catégories concernées, réservations en retard --------------------
    echo "\nContenu des alertes\n";
    check(RecordRepository::LOW_STOCK_THRESHOLD === 2, 'le seuil par défaut est la constante nommée LOW_STOCK_THRESHOLD = 2');
    $html = $managerBrowser->request('GET', '/dashboard')['body'];
    $found = $alerts($html);
    $stockAlerts = array_values(array_filter($found, static fn (array $a): bool => $a['type'] === 'low_stock'));
    $lateAlerts = array_values(array_filter($found, static fn (array $a): bool => $a['type'] === 'late_orders'));
    check(count($stockAlerts) === 2, 'deux catégories en stock bas : SUV et 4x4 (Citadine à 3 et Berline à 2 ne le sont pas)');
    $byCategory = [];
    foreach ($stockAlerts as $alert) {
        $byCategory[(int) $alert['category']] = $alert['count'];
    }
    check(($byCategory[$categoryId('4x4')] ?? null) === 0, '4x4 : 0 voiture disponible (en maintenance seulement)');
    check(($byCategory[$categoryId('SUV')] ?? null) === 1, 'SUV : 1 voiture disponible (maintenance, hors service et supprimée exclues)');
    check(!isset($byCategory[$categoryId('Berline')]) && !isset($byCategory[$categoryId('Citadine')]), 'exactement 2 disponibles : « moins de N » est strict, pas d’alerte');
    check(!isset($byCategory[$categoryId('Minibus')]), 'une catégorie sans aucune voiture ne déclenche pas d’alerte');
    check($stockAlerts[0]['count'] <= $stockAlerts[1]['count'], 'les catégories les plus dégarnies sont affichées en premier');
    check(count($lateAlerts) === 1 && $lateAlerts[0]['count'] === count($late), 'réservations en retard : ' . count($late) . ' (hier et il y a 10 jours seulement)');
    check(str_contains($html, '0 voiture disponible') && str_contains($html, '1 voiture disponible'), 'le texte accorde « voiture » au singulier');
    check(str_contains($html, 'moins de 2'), 'le seuil est rappelé dans le texte');

    // 3. Pas la couleur seule : chaque alerte a une icône ET un texte ---------------------
    echo "\nIcône et texte\n";
    foreach ($found as $alert) {
        $label = $alert['type'] === 'low_stock' ? 'Stock bas' : 'Retard';
        check(
            str_contains($alert['html'], '<svg') && str_contains($alert['html'], 'aria-hidden="true"'),
            'alerte « ' . $label . ' » (' . $alert['type'] . ($alert['category'] !== null ? ' #' . $alert['category'] : '') . ') : icône décorative masquée aux lecteurs d’écran'
        );
        check(str_contains(strip_tags($alert['html']), $label), 'alerte « ' . $label . ' » : le texte « ' . $label . ' » est écrit, sans dépendre de la couleur');
    }

    // 4. Égalité : nombre affiché = nombre de lignes de la liste liée ---------------------
    echo "\nÉgalité alerte / liste liée\n";
    foreach (['gestionnaire' => [$managerBrowser, $manager], 'administrateur' => [$adminBrowser, $admin]] as $who => [$browser, $user]) {
        foreach ($alerts($browser->request('GET', '/dashboard')['body']) as $alert) {
            $query = [];
            parse_str((string) parse_url($alert['href'], PHP_URL_QUERY), $query);
            $path = (string) parse_url($alert['href'], PHP_URL_PATH);
            $entity = $path === '/produits' ? 'products' : 'orders';
            $serviceRows = 0;
            for ($page = 1; $page <= 20; $page++) {
                $rows = $service->list($entity, $query + ['page' => (string) $page], $user);
                $serviceRows += count($rows);
                if (count($rows) < 25) {
                    break;
                }
            }
            $name = $who . ' / ' . $alert['type'] . ($alert['category'] !== null ? ' #' . $alert['category'] : '');
            check($alert['count'] === $serviceRows, $name . ' : chiffre affiché (' . $alert['count'] . ') = lignes de la liste, côté service (' . $serviceRows . ')');
            $httpRows = $httpRowCount($browser, $alert['href']);
            check($alert['count'] === $httpRows, $name . ' : chiffre affiché (' . $alert['count'] . ') = lignes de la page liée, côté HTTP (' . $httpRows . ')');
        }
    }

    // 5. Les liens ouvrent bien des listes déjà filtrées ----------------------------------
    echo "\nListes filtrées\n";
    $lateAlert = $lateAlerts[0];
    check($lateAlert['href'] === '/commandes?retard=1', 'le lien « retard » pointe vers /commandes?retard=1');
    $list = $managerBrowser->request('GET', $lateAlert['href']);
    foreach ($late as $label => $order) {
        check(str_contains($list['body'], $order['reference']), 'la liste des retards contient la réservation « ' . $label . ' »');
    }
    foreach ($notLate as $label => $order) {
        check(!str_contains($list['body'], $order['reference']), 'la liste des retards exclut « ' . $label . ' »');
    }
    check(str_contains($list['body'], 'data-active-filters') && str_contains($list['body'], 'En retard'), 'la liste rappelle le filtre « en retard » actif');
    check(str_contains($list['body'], 'name="retard" value="1"'), 'le filtre « en retard » est conservé quand on relance une recherche');
    $stockAlert = $stockAlerts[0];
    check(
        $stockAlert['href'] === '/produits?status=disponible&category=' . $stockAlert['category'],
        'le lien « stock bas » pointe vers /produits filtré sur la catégorie et le statut disponible'
    );
    $list = $managerBrowser->request('GET', $stockAlert['href']);
    check($list['status'] === 200 && str_contains($list['body'], 'value="' . $stockAlert['category'] . '"'), 'la liste des voitures ouvre la catégorie concernée');
    $unfiltered = $managerBrowser->request('GET', '/commandes?retard=oui');
    check($unfiltered['status'] === 200 && str_contains($unfiltered['body'], $notLate['terminee']['reference']), 'valeur de filtre invalide (retard=oui) : ignorée, aucune erreur');

    // 6. Les alertes suivent les données --------------------------------------------------
    echo "\nMise à jour des alertes\n";
    $makeCar('4x4');
    $makeCar('4x4');
    $pdo->exec("UPDATE \"order\" SET status = 'terminee' WHERE id = " . $late['hier']['id']);
    $after = $alerts($managerBrowser->request('GET', '/dashboard')['body']);
    $afterStock = array_values(array_filter($after, static fn (array $a): bool => $a['type'] === 'low_stock'));
    $afterLate = array_values(array_filter($after, static fn (array $a): bool => $a['type'] === 'late_orders'));
    check(count($afterStock) === 1 && $afterStock[0]['category'] === $categoryId('SUV'), 'la catégorie 4x4 sort des alertes dès qu’elle a 2 voitures disponibles');
    check(count($afterLate) === 1 && $afterLate[0]['count'] === 1, 'une réservation rendue (terminée) sort des retards : 1 restante');
    $pdo->exec("UPDATE \"order\" SET status = 'terminee' WHERE id = " . $late['il_y_a_10_jours']['id']);
    $makeCar('SUV');
    $page = $managerBrowser->request('GET', '/dashboard')['body'];
    check($alerts($page) === [] && str_contains($page, 'data-alert="none"') && str_contains($page, 'Aucune alerte'), 'sans alerte : message « Aucune alerte » avec icône, pas une zone vide');

    echo "\nAlertes du tableau de bord : tous les tests sont passés.\n";
} finally {
    proc_terminate($server);
    proc_close($server);
    foreach ([$databaseFile, $databaseFile . '-wal', $databaseFile . '-shm'] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
}
