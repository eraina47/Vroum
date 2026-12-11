<?php

declare(strict_types=1);

use Vroum\Repositories\RecordRepository;
use Vroum\Repositories\UserRepository;
use Vroum\Services\AvailabilityService;
use Vroum\Services\RecordService;

/*
 * Étape 13 — navigation et retours utilisateur. Test de bout en bout sur le vrai serveur PHP
 * et une base SQLite temporaire :
 *   1. chaque liste vide donne une consigne ;
 *   2. les pages 400 / 403 / 404 / 500 n'affichent aucune trace technique et proposent un retour valide ;
 *   3. tout POST réussi répond par une redirection 303 (le rafraîchissement ne renvoie jamais le
 *      formulaire) et la page de destination se recharge sans erreur ;
 *   4. tous les formulaires POST sont couverts par le script d'envoi de public/js/vroum.js ;
 *   5. chaque écran se recharge (équivalent HTTP du bouton « retour » / F5) sans erreur.
 */

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
require $root . '/database/cli_bootstrap.php';
require __DIR__ . '/support/route_harness.php';

/** Aucune trace technique ne doit apparaître dans une page d'erreur. */
function assert_no_technical_trace(string $body, string $label): void
{
    $forbidden = [
        'Stack trace', 'Fatal error', 'Warning:', 'Notice:', 'Deprecated:', 'Exception', 'SQLSTATE', 'PDO',
        '.php', '/home/', '/vendor/', 'Uncaught', '#0 ', 'Traceback', 'thrown in',
    ];
    foreach ($forbidden as $needle) {
        check(!str_contains($body, $needle), $label . ' : aucune trace technique (« ' . trim($needle) . ' »)');
    }
}

$databaseFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_nav_' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('VROUM_DB_PATH=' . $databaseFile);
$pdo = connect_database();
$users = new UserRepository($pdo);
$password = 'mot-de-passe-test-12';
$hash = password_hash($password, PASSWORD_DEFAULT);
foreach ([
    'client@test.example' => ['Client Test', 'utilisateur'],
    'manager@test.example' => ['Gestionnaire Test', 'gestionnaire'],
    'admin@test.example' => ['Admin Test', 'administrateur'],
] as $email => [$name, $role]) {
    $users->create($name, $email, $hash);
    $account = $users->findByEmail($email);
    if ($account === null || !$users->updateRole((int) $account['id'], $role)) {
        throw new RuntimeException('Impossible de préparer le compte ' . $email);
    }
}
// Base « vide » : seuls les comptes existent (la création d'un compte crée aussi une fiche client).
$pdo->exec('DELETE FROM customer');

[$server, $baseUrl] = start_test_server($root, $databaseFile);
try {
    $anonymous = new Browser($baseUrl);
    $client = new Browser($baseUrl);
    $manager = new Browser($baseUrl);
    $admin = new Browser($baseUrl);
    $client->login('client@test.example', $password);
    $manager->login('manager@test.example', $password);
    $admin->login('admin@test.example', $password);

    // 1. Listes vides ------------------------------------------------------------------------
    echo "\nListes vides : une consigne, jamais un simple « vide »\n";
    $page = static fn (Browser $who, string $path): string => $who->request('GET', $path)['body'];

    $assertBreadcrumb = static function (string $body, string $lastLabel, string $context): void {
        check(
            preg_match('/<nav class="v-breadcrumb" aria-label="Fil d\'Ariane">(.*?)<\/nav>/s', $body, $nav) === 1,
            $context . ' : fil d’Ariane present et nomme pour les technologies d’assistance'
        );
        if (!isset($nav[1])) {
            return;
        }
        preg_match_all('/<li([^>]*)>(.*?)<\/li>/s', $nav[1], $items, PREG_SET_ORDER);
        check(count($items) >= 2, $context . ' : au moins deux niveaux');
        foreach ($items as $index => $item) {
            $isLast = $index === count($items) - 1;
            check(
                $isLast ? !str_contains($item[2], '<a ') : str_contains($item[2], '<a '),
                $context . ($isLast ? ' : dernier niveau non cliquable' : ' : niveau parent cliquable')
            );
        }
        $lastText = trim(html_entity_decode(strip_tags((string) ($items[count($items) - 1][2] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        check($lastText === $lastLabel, $context . ' : dernier niveau « ' . $lastLabel . ' »');
    };

    $body = $page($client, '/commandes');
    check(str_contains($body, 'Aucune réservation.') && str_contains($body, 'Parcourez les voitures') && str_contains($body, 'href="/accueil"'),
        'client, /commandes : « Aucune réservation. Parcourez les voitures » + lien vers le catalogue');
    $body = $page($manager, '/commandes/historique');
    check(str_contains($body, 'Aucune réservation terminée ou annulée') && str_contains($body, 'Elles apparaîtront ici'),
        'gestionnaire, /commandes/historique : consigne');
    $body = $page($manager, '/commandes');
    check(str_contains($body, 'Aucune réservation pour le moment') && str_contains($body, 'dès qu’elles seront envoyées'),
        'gestionnaire, /commandes : consigne');
    $body = $page($manager, '/clients');
    check(str_contains($body, 'Aucun client enregistré') && str_contains($body, 'Créer un client'),
        'gestionnaire, /clients : consigne + bouton de création');
    $body = $page($manager, '/produits');
    check(str_contains($body, 'Aucun véhicule enregistré') && str_contains($body, 'Créer un véhicule'),
        'gestionnaire, /produits : consigne + bouton de création');
    $body = $page($manager, '/clients?q=zzzz');
    check(str_contains($body, 'Aucun résultat pour ces critères') && str_contains($body, 'Réinitialiser les filtres'),
        'liste filtrée sans résultat : consigne + lien de réinitialisation');
    $body = $page($manager, '/corbeille');
    check(str_contains($body, 'La corbeille est vide') && str_contains($body, 'pourront être restaurés'), 'corbeille vide : consigne');
    $body = $page($manager, '/dashboard');
    check(str_contains($body, 'Aucun chiffre d’affaires sur cette période.'), 'tableau de bord sans chiffre d’affaires : consigne');
    $body = $page($anonymous, '/catalogue');
    check(str_contains($body, 'Aucune voiture n’est proposée pour le moment'), 'catalogue public vide : consigne');
    $body = $page($client, '/accueil?q=zzzz');
    check(str_contains($body, 'Aucune voiture ne correspond') && str_contains($body, 'Réinitialiser la recherche'), 'accueil, recherche sans résultat : consigne');
    $body = $page($client, '/accueil/recherche?q=zzzz');
    check(str_contains($body, 'Essayez un autre nom'), 'recherche rapide sans résultat : consigne');
    $body = $page($admin, '/admin/journal?from=2000-01-01&to=2000-01-02');
    check(str_contains($body, 'Aucun événement pour ces filtres') && str_contains($body, 'réinitialisez les filtres'), 'journal d’audit filtré : consigne');

    // 2. Pages d'erreur ------------------------------------------------------------------------
    echo "\nPages 400 / 403 / 404 / 500\n";
    $notFound = $anonymous->request('GET', '/page-qui-n-existe-pas');
    check($notFound['status'] === 404 && str_contains($notFound['body'], 'Page introuvable'), '404 anonyme : statut et titre');
    check(str_contains($notFound['body'], 'href="/catalogue"') && !str_contains($notFound['body'], 'Retour aux produits'), '404 anonyme : retour vers le catalogue public');
    assert_no_technical_trace($notFound['body'], '404 anonyme');

    $notFound = $client->request('GET', '/commandes/999999');
    check($notFound['status'] === 404, '404 client : réservation inconnue');
    check(str_contains($notFound['body'], 'href="/accueil"') && !str_contains($notFound['body'], '/produits'), '404 client : le retour mène à /accueil (pas à une page interdite)');
    assert_no_technical_trace($notFound['body'], '404 client');

    $notFound = $manager->request('GET', '/clients/999999');
    check($notFound['status'] === 404, '404 gestionnaire : client inconnu');
    $badEntity = $admin->request('POST', '/corbeille/inconnu/1/purge', ['_csrf' => $admin->csrf('/corbeille'), 'confirm_irreversible' => '1', 'confirmation' => 'SUPPRIMER']);
    check($badEntity['status'] === 404, '404 : purge d’un type inconnu');
    assert_no_technical_trace($badEntity['body'], '404 purge');

    foreach (['/produits', '/dashboard', '/admin/utilisateurs', '/commandes/historique'] as $path) {
        $forbidden = $client->request('GET', $path);
        check($forbidden['status'] === 403, '403 client : GET ' . $path);
        check(str_contains($forbidden['body'], 'Accès refusé') && str_contains($forbidden['body'], 'href="/accueil"') && !str_contains($forbidden['body'], 'Retour aux produits'),
            '403 ' . $path . ' : message clair et retour vers /accueil');
        assert_no_technical_trace($forbidden['body'], '403 ' . $path);
    }

    $badCsrf = $client->request('POST', '/commandes', ['_csrf' => 'invalide']);
    check($badCsrf['status'] === 400 && str_contains($badCsrf['body'], 'Aucune modification n’a été enregistrée'), '400 : jeton CSRF invalide');
    assert_no_technical_trace($badCsrf['body'], '400');

    // 3. POST réussi -> 303 -> page rechargeable ----------------------------------------------
    echo "\nRedirection après POST (pas de renvoi de formulaire au rafraîchissement)\n";
    $pdo->exec("INSERT OR IGNORE INTO category (name) VALUES ('Citadine')");
    $categoryId = (string) $pdo->query("SELECT id FROM category WHERE name = 'Citadine'")->fetchColumn();
    $managerUser = $users->findByEmail('manager@test.example');
    $service = new RecordService(new RecordRepository($pdo), new AvailabilityService($pdo));
    $carId = $service->create('products', [
        'category_id' => $categoryId, 'brand' => 'Toyota', 'model' => 'Yaris', 'year' => '2023', 'seats' => '5',
        'transmission' => 'manuelle', 'fuel' => 'essence', 'doors' => '5', 'luggage' => '2', 'air_conditioning' => '1',
        'price_per_day' => '5000', 'deposit_amount' => '30000', 'status' => 'disponible', 'plate_number' => 'NV-001-AA', 'description' => '',
    ], $managerUser);
    $assertBreadcrumb($page($manager, '/produits/' . $carId), 'Toyota Yaris', 'fiche véhicule');
    $assertBreadcrumb($page($client, '/voitures/' . $carId), 'Toyota Yaris', 'détail public du véhicule');
    $assertBreadcrumb($page($anonymous, '/login'), 'Connexion', 'formulaire de connexion');
    $assertBreadcrumb($page($anonymous, '/register'), 'Créer un compte', 'formulaire d’inscription');
    $assertBreadcrumb($page($anonymous, '/forgot-password'), 'Mot de passe oublié', 'formulaire de récupération du mot de passe');
    $assertBreadcrumb($page($manager, '/produits/new'), 'Créer un véhicule', 'formulaire véhicule');
    $assertBreadcrumb($page($manager, '/clients/new'), 'Créer un client', 'formulaire client');
    $assertBreadcrumb($page($client, '/commandes/nouveau'), 'Créer une réservation', 'formulaire réservation');
    $assertBreadcrumb($page($client, '/profil'), 'Mon compte', 'formulaire profil');
    $assertBreadcrumb($page($client, '/profil/mot-de-passe'), 'Changer le mot de passe', 'formulaire mot de passe');
    $assertBreadcrumb($page($admin, '/admin/utilisateurs'), 'Gestion des comptes', 'formulaires comptes admin');
    $pdo->exec("INSERT INTO customer (name, email, user_id) SELECT display_name, email, id FROM \"user\" WHERE email = 'client@test.example'");

    $assertPostRedirect = static function (Browser $who, string $path, array $data, string $expectedLocation, string $label): ?string {
        $result = $who->request('POST', $path, $data);
        check($result['status'] === 303 && ($expectedLocation === '*' || $result['location'] === $expectedLocation),
            $label . ' : POST ' . $path . ' répond 303 vers ' . ($result['location'] ?? '?'));
        // Rafraîchir (F5) après la redirection = un simple GET de la page de destination.
        $reload = $who->request('GET', (string) $result['location']);
        check($reload['status'] === 200, $label . ' : la page de destination se recharge (200)');
        check(!str_contains($reload['body'], 'Requête non valide'), $label . ' : aucun message d’erreur au rechargement');

        return $result['location'];
    };

    $token = $manager->csrf('/clients/new');
    $location = $assertPostRedirect($manager, '/clients', ['_csrf' => $token, 'name' => 'Client Beta', 'email' => '', 'phone' => '', 'address' => ''], '*', 'création d’un client');
    preg_match('#/clients/(\d+)#', (string) $location, $m);
    $betaId = (int) ($m[1] ?? 0);
    check($betaId > 0, 'le client créé a un identifiant');
    $assertBreadcrumb($page($manager, '/clients/' . $betaId), 'Client Beta', 'fiche client');
    $assertPostRedirect($manager, '/clients/' . $betaId . '/delete', ['_csrf' => $token], '/clients', 'suppression d’un client');
    $assertPostRedirect($manager, '/clients/' . $betaId . '/restore', ['_csrf' => $token], '/corbeille', 'restauration d’un client');
    $assertPostRedirect($manager, '/profil', ['_csrf' => $token, 'display_name' => 'Gestionnaire Test', 'locale' => 'fr'], '/profil', 'mise à jour du profil');

    $clientToken = $client->csrf('/commandes/nouveau');
    $day = static fn (int $offset): string => (new DateTimeImmutable('today', new DateTimeZone('UTC')))->modify('+' . $offset . ' days')->format('Y-m-d');
    $orderLocation = $assertPostRedirect($client, '/commandes', [
        '_csrf' => $clientToken, 'pickup_date' => $day(10), 'return_date' => $day(12),
        'pickup_location' => 'Agence centrale', 'return_location' => 'Agence centrale', 'product_id' => [(string) $carId],
    ], '*', 'création d’une réservation');
    preg_match('#/commandes/(\d+)/confirmation#', (string) $orderLocation, $m);
    $orderId = (int) ($m[1] ?? 0);
    check($orderId > 0, 'la réservation créée redirige vers sa page de confirmation');
    $orderCount = static fn (): int => (int) $pdo->query('SELECT COUNT(*) FROM "order"')->fetchColumn();
    check($orderCount() === 1, 'une seule réservation après la création');
    $client->request('GET', $orderLocation);
    $client->request('GET', $orderLocation); // « rafraîchir » deux fois
    check($orderCount() === 1, 'rafraîchir la confirmation ne crée aucune réservation en double');

    $assertPostRedirect($manager, '/commandes/' . $orderId . '/decision', ['_csrf' => $token, 'decision' => 'confirm'], '/commandes/' . $orderId, 'confirmation de la réservation');
    $second = $manager->request('POST', '/commandes/' . $orderId . '/decision', ['_csrf' => $token, 'decision' => 'confirm']);
    check($second['status'] < 500, 'double envoi de la même décision : pas d’erreur serveur (HTTP ' . $second['status'] . ')');
    $assertPostRedirect($manager, '/commandes/' . $orderId . '/terminer', ['_csrf' => $token], '*', 'fin de la réservation');
    $assertPostRedirect($manager, '/voitures/' . $carId . '/disponibilite', ['_csrf' => $token, 'is_available' => '0'], '*', 'changement de disponibilité');
    $assertPostRedirect($manager, '/commandes/' . $orderId . '/delete', ['_csrf' => $token], '/commandes', 'suppression d’une réservation');
    $assertPostRedirect($manager, '/commandes/' . $orderId . '/restore', ['_csrf' => $token], '/corbeille', 'restauration d’une réservation');

    $logout = $client->request('POST', '/logout', ['_csrf' => $clientToken]);
    check($logout['status'] === 303 && $logout['location'] === '/login', 'déconnexion : redirection vers /login');
    $afterLogout = $client->request('GET', '/commandes');
    check($afterLogout['status'] === 303 && $afterLogout['location'] === '/login', '« Retour » après déconnexion : toute page protégée renvoie vers /login, sans erreur');
    $client->login('client@test.example', $password);

    // 4. Tous les formulaires POST sont couverts par le script d'envoi -------------------------
    echo "\nIndicateur d’envoi (public/js/vroum.js)\n";
    $js = (string) file_get_contents($root . '/public/js/vroum.js');
    check(str_contains($js, 'dataset.loading') && str_contains($js, "document.addEventListener('submit'"), 'vroum.js : écouteur « submit » global qui affiche le message data-loading');
    check(str_contains($js, "form.method.toLowerCase() !== 'post'"), 'vroum.js : ne concerne que les formulaires POST');
    check(str_contains($js, 'event.defaultPrevented'), 'vroum.js : un envoi annulé (confirm) ne bloque pas le bouton');
    check(str_contains($js, "addEventListener('pageshow'"), 'vroum.js : le bouton est débloqué au retour arrière (cache du navigateur)');
    $layout = (string) file_get_contents($root . '/app/Views/layout.php');
    check(str_contains($layout, '/js/vroum.js'), 'le gabarit charge vroum.js sur toutes les pages');
    $inline = shell_exec('grep -rln "\.disabled = true" ' . escapeshellarg($root . '/app/Views') . ' 2>/dev/null');
    check(trim((string) $inline) === '', 'plus aucun blocage de bouton écrit à la main dans les vues (un seul mécanisme)');
    $pages = ['/login', '/register', '/forgot-password'];
    $postForms = 0;
    foreach ($pages as $path) {
        $postForms += preg_match_all('/<form[^>]*method="post"/i', $anonymous->request('GET', $path)['body']);
    }
    check($postForms >= 3, 'les formulaires POST publics sont bien présents sur les pages chargeant vroum.js (' . $postForms . ' trouvés)');

    // 5. Chaque écran se recharge sans erreur ---------------------------------------------------
    echo "\nÉcrans rechargés deux fois (équivalent HTTP du retour arrière et de F5)\n";
    $screens = [
        'anonymous' => [$anonymous, ['/catalogue', '/login', '/register', '/forgot-password']],
        'client' => [$client, ['/accueil', '/accueil/recherche', '/commandes', '/commandes/nouveau', '/profil', '/profil/mot-de-passe', '/voitures/' . $carId]],
        'manager' => [$manager, ['/accueil', '/dashboard', '/produits', '/produits/new', '/produits/' . $carId, '/produits/' . $carId . '/edit', '/clients', '/clients/new', '/commandes', '/commandes/historique', '/commandes/nouveau', '/corbeille', '/profil']],
        'admin' => [$admin, ['/admin/utilisateurs', '/admin/journal', '/corbeille', '/dashboard']],
    ];
    $tested = [];
    foreach ($screens as $who => [$browser, $paths]) {
        foreach ($paths as $path) {
            $first = $browser->request('GET', $path);
            $again = $browser->request('GET', $path);
            check($first['status'] === 200 && $again['status'] === 200, $who . ' : GET ' . $path . ' puis rechargement → 200 (HTTP ' . $first['status'] . '/' . $again['status'] . ')');
            assert_no_technical_trace($first['body'], $who . ' ' . $path);
            $tested[] = $who . ' ' . $path;
        }
    }
    echo "\n" . count($tested) . " écrans testés.\n";

    // 6. Erreur 500 : base indisponible en cours de route ---------------------------------------
    echo "\nErreur 500\n";
    $pdo->exec('DROP TABLE order_line');
    $pdo->exec('DROP TABLE "order"');
    $broken = $manager->request('GET', '/commandes');
    check($broken['status'] === 500 && str_contains($broken['body'], 'Une erreur est survenue'), '500 : statut et message générique');
    check(str_contains($broken['body'], 'href="/accueil"'), '500 : lien de retour vers /accueil');
    assert_no_technical_trace($broken['body'], '500');
} finally {
    proc_terminate($server);
}

// 7. Erreur 500 dès le démarrage (base impossible à ouvrir) -----------------------------------
echo "\nErreur 500 au démarrage\n";
$unwritableDatabasePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_test_server.log'
    . DIRECTORY_SEPARATOR . 'not-a-database.sqlite';
[$badServer, $badUrl] = start_test_server($root, $unwritableDatabasePath);
try {
    $bootFailure = (new Browser($badUrl))->request('GET', '/catalogue');
    check($bootFailure['status'] === 500 && str_contains($bootFailure['body'], 'Une erreur est survenue'), '500 au démarrage : statut et message générique');
    assert_no_technical_trace($bootFailure['body'], '500 au démarrage');
} finally {
    proc_terminate($badServer);
}

echo "\nTous les contrôles de navigation et de retours utilisateur sont passés.\n";
