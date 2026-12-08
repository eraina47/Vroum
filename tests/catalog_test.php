<?php

declare(strict_types=1);

use Vroum\Controllers\CatalogController;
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
) {
    throw new RuntimeException('La page d’accueil ne présente pas les voitures ou statuts attendus.');
}

$_SESSION = [];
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

echo "Tests du catalogue et de l’accueil réussis.\n";
