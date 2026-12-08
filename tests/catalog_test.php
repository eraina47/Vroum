<?php

declare(strict_types=1);

use Vroum\Controllers\CatalogController;
use Vroum\Controllers\ProductController;
use Vroum\Repositories\RecordRepository;
use Vroum\Services\AvailabilityService;
use Vroum\Services\RecordService;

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
$insertProduct = $pdo->prepare(
    'INSERT INTO product
        (category_id, brand, model, year, seats, transmission, fuel, doors, luggage,
         air_conditioning, price_per_day, deposit_amount, image_path, status, plate_number)
     VALUES (1, :brand, :model, 2025, 5, \'automatique\', \'hybride\', 5, 3, 1, 7500, 30000,
             \'/images/cars/\' || :id || \'.png\', :status, :plate_number)'
);
$productIds = [];
foreach ([
    ['id' => 1, 'brand' => 'Renault', 'model' => 'Clio', 'status' => 'disponible'],
    ['id' => 2, 'brand' => 'Toyota', 'model' => 'Yaris', 'status' => 'disponible'],
    ['id' => 3, 'brand' => 'Peugeot', 'model' => '208', 'status' => 'maintenance'],
] as $product) {
    $insertProduct->execute([
        ':id' => $product['id'],
        ':brand' => $product['brand'],
        ':model' => $product['model'],
        ':status' => $product['status'],
        ':plate_number' => 'CAT-' . $product['id'],
    ]);
    $productIds[$product['id']] = (int) $pdo->lastInsertId();
}

$pdo->exec("INSERT INTO customer (name) VALUES ('Client du catalogue')");
$customerId = (int) $pdo->lastInsertId();
$today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
$order = $pdo->prepare(
    'INSERT INTO "order"
        (reference, customer_id, status, pickup_date, return_date, pickup_location, return_location)
     VALUES (\'CAT-ORDER\', :customer_id, \'en_cours\', :pickup_date, :return_date, \'Agence\', \'Agence\')'
);
$order->execute([
    ':customer_id' => $customerId,
    ':pickup_date' => $today->modify('-1 day')->format('Y-m-d'),
    ':return_date' => $today->modify('+3 days')->format('Y-m-d'),
]);
$pdo->prepare(
    'INSERT INTO order_line (order_id, product_id, product_name_snapshot, quantity, unit_price_cents)
     VALUES (:order_id, :product_id, \'Renault Clio\', 1, 7500)'
)->execute([
    ':order_id' => (int) $pdo->lastInsertId(),
    ':product_id' => $productIds[1],
]);

$controller = new CatalogController(
    new RecordService(new RecordRepository($pdo)),
    new AvailabilityService($pdo)
);
$_GET = [];
$_SESSION = [
    'current_user' => [
        'id' => 7,
        'display_name' => 'Gestionnaire test',
        'role' => 'gestionnaire',
    ],
];
ob_start();
$controller->home();
$home = (string) ob_get_clean();
if (
    substr_count($home, '<article class="card') !== 3
    || !str_contains($home, 'Toutes les voitures')
    || !str_contains($home, 'Places')
    || !str_contains($home, 'Boîte')
    || !str_contains($home, 'Carburant')
    || !str_contains($home, 'Disponible')
    || !str_contains($home, 'Indisponible')
    || !str_contains($home, 'En maintenance')
    || !str_contains($home, 'Louée jusqu’au ' . $today->modify('+3 days')->format('d/m/Y'))
    || substr_count($home, 'Voir / Réserver') !== 3
    || str_contains($home, 'href="/catalogue"')
    || !str_contains($home, 'action="/accueil"')
    || !str_contains($home, 'id="catalog_q"')
    || str_contains($home, 'id="pickup_date"')
) {
    throw new RuntimeException('La page d’accueil ne présente pas les voitures ou statuts attendus.');
}

$_GET = [
    'q' => 'Toyota',
<<<<<<< HEAD
    'pickup_location' => 'Paris',
    'pickup_date' => $today->modify('+10 days')->format('Y-m-d'),
    'return_date' => $today->modify('+12 days')->format('Y-m-d'),
];
ob_start();
$controller->search();
$searchForm = (string) ob_get_clean();
if (
    !str_contains($searchForm, 'action="/accueil/recherche"')
    || !str_contains($searchForm, 'value="Toyota"')
    || str_contains($searchForm, 'value="Paris"')
    || str_contains($searchForm, 'Date de départ')
    || !str_contains($searchForm, 'href="/produits/' . $productIds[2] . '?_catalog=home&amp;q=Toyota"')
) {
    throw new RuntimeException('La recherche par nom n’affiche pas les résultats cliquables vers les fiches.');
}

$_GET = [];
=======
    'pickup_location' => 'Agence centrale',
    'pickup_date' => $today->format('Y-m-d'),
    'return_date' => $today->modify('+1 day')->format('Y-m-d'),
];
ob_start();
$controller->home();
$searchedHome = (string) ob_get_clean();
if (
    substr_count($searchedHome, '<article class="card') !== 1
    || !str_contains($searchedHome, '75,00 € estimés')
    || !str_contains($searchedHome, 'Agence centrale')
    || !str_contains($searchedHome, 'return=%2Faccueil%3Fq%3DToyota')
) {
    throw new RuntimeException('La recherche de la page d’accueil ou son estimation est incorrecte.');
}

$_GET['available_only'] = '1';
ob_start();
$controller->home();
$availableHome = (string) ob_get_clean();
if (substr_count($availableHome, '<article class="card') !== 1) {
    throw new RuntimeException('Le filtre de disponibilité ne respecte pas la période demandée.');
}

$_GET['budget_max'] = '74.99';
ob_start();
$controller->home();
$overBudgetHome = (string) ob_get_clean();
if (
    str_contains($overBudgetHome, '<article class="card')
    || !str_contains($overBudgetHome, 'Aucune voiture ne correspond')
) {
    throw new RuntimeException('Le budget maximum ne filtre pas le total estimé.');
}

$_GET = ['pickup_date' => $today->format('Y-m-d')];
ob_start();
$controller->home();
$invalidPeriodHome = (string) ob_get_clean();
if (!str_contains($invalidPeriodHome, 'Saisissez des dates de départ et de retour valides')) {
    throw new RuntimeException('Une période de recherche invalide n’est pas signalée.');
}

$productController = new ProductController(new RecordService(new RecordRepository($pdo)));
$_GET = ['return' => '/accueil?q=Toyota&page=2'];
ob_start();
$productController->show((string) $productIds[2]);
$productDetail = (string) ob_get_clean();
if (!str_contains($productDetail, 'href="/accueil?q=Toyota&amp;page=2"')) {
    throw new RuntimeException('Le retour depuis une fiche ne conserve pas les paramètres de recherche.');
}

>>>>>>> 7daf91e5ff740213ac3a5d9e2661933699b5a585
$_SESSION = [];
$_GET = [];
ob_start();
$controller->index();
$publicCatalog = (string) ob_get_clean();
if (
    substr_count($publicCatalog, '<article class="card') !== 2
    || str_contains($publicCatalog, 'Voir / Réserver')
    || preg_match('/>\s*Voir\s*<\/a>/', $publicCatalog) !== 1
    || str_contains($publicCatalog, 'En maintenance')
    || !str_contains($publicCatalog, 'href="/catalogue"')
) {
    throw new RuntimeException('Le catalogue public n’est pas limité à une lecture sans réservation.');
}

$_SESSION = [
    'current_user' => [
        'id' => 7,
        'display_name' => 'Gestionnaire test',
        'role' => 'gestionnaire',
    ],
];
ob_start();
$controller->index();
$managerCatalog = (string) ob_get_clean();
if ($managerCatalog !== '') {
    throw new RuntimeException('Le catalogue public reste accessible aux rôles de gestion.');
}

$_SESSION = [
    'current_user' => [
        'id' => 8,
        'display_name' => 'Visiteur test',
        'role' => 'visiteur',
    ],
];
ob_start();
$controller->index();
$visitorCatalog = (string) ob_get_clean();
if (
    substr_count($visitorCatalog, '<article class="card') !== 2
    || str_contains($visitorCatalog, 'Voir / Réserver')
    || !str_contains($visitorCatalog, 'href="/catalogue"')
) {
    throw new RuntimeException('Le rôle visiteur ne voit pas le catalogue public en lecture seule.');
}

<<<<<<< HEAD
$insertFleet = $pdo->prepare(
    'INSERT INTO product
        (category_id, brand, model, year, seats, transmission, fuel, doors, luggage,
         air_conditioning, price_per_day, deposit_amount, status, plate_number)
     VALUES (1, \'Vroum\', :model, 2025, 4, \'automatique\', \'hybride\', 5, 2, 1, 5000, 0,
             \'disponible\', :plate_number)'
);
for ($index = 1; $index <= 13; $index++) {
    $insertFleet->execute([
        ':model' => sprintf('Fleet %02d', $index),
        ':plate_number' => sprintf('FLEET-%03d', $index),
    ]);
}

$pickupDate = $today->modify('+10 days')->format('Y-m-d');
$returnDate = $today->modify('+12 days')->format('Y-m-d');
$_GET = [
    'q' => 'fleet',
    'pickup_location' => 'Paris',
    'pickup_date' => $pickupDate,
    'return_date' => $returnDate,
    'category' => '1',
    'transmission' => 'automatique',
    'fuel' => 'hybride',
    'seats' => '4',
    'max_budget' => '100',
    'sort' => 'price_asc',
];
=======
for ($index = 4; $index <= 13; $index++) {
    $insertProduct->execute([
        ':id' => $index,
        ':brand' => 'Marque ' . $index,
        ':model' => 'Modèle ' . $index,
        ':status' => 'disponible',
        ':plate_number' => 'CAT-' . $index,
    ]);
}
>>>>>>> 7daf91e5ff740213ac3a5d9e2661933699b5a585
$_SESSION = [
    'current_user' => [
        'id' => 7,
        'display_name' => 'Gestionnaire test',
        'role' => 'gestionnaire',
    ],
];
<<<<<<< HEAD
ob_start();
$controller->home();
$firstSearchPage = (string) ob_get_clean();
if (
    substr_count($firstSearchPage, '<article class="card') !== 12
    || !str_contains($firstSearchPage, '13 voitures trouvées')
    || !str_contains($firstSearchPage, '100,00 €')
    || !str_contains($firstSearchPage, 'pickup_location=Paris')
    || !str_contains($firstSearchPage, 'page=2')
) {
    throw new RuntimeException('La recherche catalogue, le tarif total ou la pagination sont incorrects.');
}

$_GET['page'] = '2';
ob_start();
$controller->home();
$secondSearchPage = (string) ob_get_clean();
if (
    substr_count($secondSearchPage, '<article class="card') !== 1
    || !str_contains($secondSearchPage, 'pickup_date=' . $pickupDate)
    || !str_contains($secondSearchPage, 'pickup_location=Paris')
) {
    throw new RuntimeException('La pagination ne conserve pas les paramètres de recherche.');
}

$_GET = [
    '_catalog' => 'home',
    'q' => 'fleet',
    'pickup_location' => 'Paris',
    'pickup_date' => $pickupDate,
    'return_date' => $returnDate,
    'page' => '2',
];
ob_start();
(new ProductController(new RecordService(new RecordRepository($pdo))))->show((string) $productIds[2]);
$productDetail = (string) ob_get_clean();
if (!str_contains($productDetail, 'href="/accueil?q=fleet&amp;pickup_location=Paris')) {
    throw new RuntimeException('Le retour depuis une fiche véhicule ne conserve pas la recherche.');
}

$_GET = [
    'q' => 'Renault',
    'pickup_date' => $today->modify('+1 day')->format('Y-m-d'),
    'return_date' => $today->modify('+2 days')->format('Y-m-d'),
    'available_only' => '1',
];
ob_start();
$controller->home();
$unavailableSearch = (string) ob_get_clean();
if (
    substr_count($unavailableSearch, '<article class="card') !== 0
    || !str_contains($unavailableSearch, 'Aucune voiture ne correspond')
    || !str_contains($unavailableSearch, 'Réinitialiser la recherche')
) {
    throw new RuntimeException('La disponibilité sur la période ou le message sans résultat est incorrect.');
=======
$_GET = ['page' => '2'];
ob_start();
$controller->home();
$secondPage = (string) ob_get_clean();
if (
    substr_count($secondPage, '<article class="card') !== 1
    || !str_contains($secondPage, '13 voiture(s) trouvée(s)')
    || !str_contains($secondPage, 'page=2')
) {
    throw new RuntimeException('La pagination serveur ne conserve pas le décompte ou la page courante.');
>>>>>>> 7daf91e5ff740213ac3a5d9e2661933699b5a585
}

echo "Tests du catalogue et de l’accueil réussis.\n";
