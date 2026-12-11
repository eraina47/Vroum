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
    'INSERT INTO order_line (order_id, product_id, product_name_snapshot, quantity, unit_price_ariary)
     VALUES (:order_id, :product_id, \'Renault Clio\', 1, 7500)'
)->execute([
    ':order_id' => (int) $pdo->lastInsertId(),
    ':product_id' => $productIds[1],
]);

$controller = new CatalogController(
    new RecordService(new RecordRepository($pdo), new AvailabilityService($pdo)),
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
    || !str_contains($home, 'Rendre disponible')
    || !str_contains($home, 'action="/voitures/' . $productIds[1] . '/disponibilite"')
    || str_contains($home, 'Rendre indisponible')
    || substr_count($home, 'Voir / Réserver') !== 3
    || str_contains($home, 'href="/catalogue"')
    || !str_contains($home, 'action="/accueil"')
    || !str_contains($home, 'id="catalog_q"')
    || !str_contains($home, 'id="pickup_date"')
) {
    throw new RuntimeException('La page d’accueil ne présente pas les voitures ou statuts attendus.');
}

$_GET = [
    'q' => 'Toyota',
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
    || !str_contains($searchForm, 'href="/voitures/' . $productIds[2] . '?_catalog=home&amp;q=Toyota"')
) {
    throw new RuntimeException('La recherche par nom n’affiche pas les résultats cliquables vers les fiches.');
}

$_GET = [];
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
    'max_budget' => '10000',
    'sort' => 'price_asc',
];
$_SESSION = [
    'current_user' => [
        'id' => 7,
        'display_name' => 'Gestionnaire test',
        'role' => 'gestionnaire',
    ],
];
ob_start();
$controller->home();
$firstSearchPage = (string) ob_get_clean();
if (
    substr_count($firstSearchPage, '<article class="card') !== 12
    || !str_contains($firstSearchPage, '13 voitures trouvées')
    || !str_contains($firstSearchPage, '10 000 Ar')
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
(new ProductController(new RecordService(new RecordRepository($pdo), new AvailabilityService($pdo))))
    ->show((string) $productIds[2]);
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
}

$productController = new ProductController(
    new RecordService(new RecordRepository($pdo), new AvailabilityService($pdo))
);
$recordService = new RecordService(new RecordRepository($pdo), new AvailabilityService($pdo));
$_GET = [];
$_SESSION = [
    'current_user' => [
        'id' => 7,
        'display_name' => 'Gestionnaire test',
        'role' => 'gestionnaire',
    ],
];
$detailForm = static function (string $html, int $productId): string {
    $pattern = '~<form[^>]*action="/voitures/' . $productId
        . '/disponibilite"[^>]*>.*?</form>~s';
    if (preg_match($pattern, $html, $matches) !== 1) {
        throw new RuntimeException('Le formulaire de disponibilité est absent de la fiche véhicule.');
    }

    return $matches[0];
};
$managedProductId = $productIds[2];
ob_start();
$productController->vehicleDetail((string) $managedProductId);
$detail = (string) ob_get_clean();
if (
    !str_contains($detailForm($detail, $managedProductId), 'name="availability" value="unavailable"')
    || !str_contains($detailForm($detail, $managedProductId), '>Indisponible</button>')
) {
    throw new RuntimeException('La fiche ne permet pas de rendre indisponible une voiture disponible.');
}

if ($recordService->setVehicleAvailability($managedProductId, false) !== null) {
    throw new RuntimeException('La voiture ne peut pas être rendue indisponible.');
}
ob_start();
$controller->home();
$home = (string) ob_get_clean();
ob_start();
$productController->vehicleDetail((string) $managedProductId);
$detail = (string) ob_get_clean();
if (
    !str_contains($detailForm($home, $managedProductId), 'name="availability" value="available"')
    || !str_contains($detailForm($detail, $managedProductId), 'name="availability" value="available"')
) {
    throw new RuntimeException('L’accueil et la fiche ne reflètent pas l’indisponibilité du véhicule.');
}

if ($recordService->setVehicleAvailability($managedProductId, true) !== null) {
    throw new RuntimeException('La voiture ne peut pas être rendue disponible.');
}
ob_start();
$controller->home();
$home = (string) ob_get_clean();
ob_start();
$productController->vehicleDetail((string) $managedProductId);
$detail = (string) ob_get_clean();
if (
    preg_match(
        '~<form[^>]*action="/voitures/' . $managedProductId . '/disponibilite"~',
        $home
    ) === 1
    || !str_contains($detailForm($detail, $managedProductId), 'name="availability" value="unavailable"')
) {
    throw new RuntimeException('L’accueil affiche une action indisponibilité ou la fiche a un état incorrect.');
}

echo "Tests du catalogue et de l’accueil réussis.\n";
