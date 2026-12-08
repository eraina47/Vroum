<?php

declare(strict_types=1);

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

$insertVehicle = $pdo->prepare(
    'INSERT INTO product
        (category_id, brand, model, year, seats, transmission, fuel, doors, luggage,
         air_conditioning, price_per_day, deposit_amount, image_path, status, plate_number)
     VALUES (:category_id, :brand, :model, 2025, 5, \'automatique\', \'hybride\', 5, 3,
             1, 7500, 30000, :image_path, :status, :plate_number)'
);
foreach ([
    ['category_id' => 1, 'brand' => 'Renault', 'model' => 'Clio', 'status' => 'disponible'],
    ['category_id' => 1, 'brand' => 'Toyota', 'model' => 'Yaris', 'status' => 'disponible'],
    ['category_id' => 1, 'brand' => 'Peugeot', 'model' => '508', 'status' => 'maintenance'],
    ['category_id' => 2, 'brand' => 'Peugeot', 'model' => '508', 'status' => 'disponible'],
] as $index => $vehicle) {
    $id = $index + 1;
    $insertVehicle->execute([
        ':category_id' => $vehicle['category_id'],
        ':brand' => $vehicle['brand'],
        ':model' => $vehicle['model'],
        ':image_path' => '/images/cars/' . $id . '.png',
        ':status' => $vehicle['status'],
        ':plate_number' => 'PRIVATE-' . $id,
    ]);
}

$pdo->exec("INSERT INTO customer (name, email) VALUES ('Client privé', 'private@example.test')");
$customerId = (int) $pdo->lastInsertId();
$today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
$order = $pdo->prepare(
    'INSERT INTO "order"
        (reference, customer_id, status, pickup_date, return_date, pickup_location, return_location)
     VALUES (\'PRIVATE-ORDER\', :customer_id, \'en_cours\', :pickup_date, :return_date, \'Agence\', \'Agence\')'
);
$order->execute([
    ':customer_id' => $customerId,
    ':pickup_date' => $today->modify('-1 day')->format('Y-m-d'),
    ':return_date' => $today->modify('+3 days')->format('Y-m-d'),
]);
$pdo->prepare(
    'INSERT INTO order_line (order_id, product_id, product_name_snapshot, quantity, unit_price_cents)
     VALUES (:order_id, 1, \'Renault Clio\', 1, 7500)'
)->execute([':order_id' => (int) $pdo->lastInsertId()]);

$controller = new ProductController(
    new RecordService(new RecordRepository($pdo), new AvailabilityService($pdo))
);
$_GET = [];
$_SESSION = [];
ob_start();
$controller->vehicleDetail('1');
$unavailableVehicle = (string) ob_get_clean();
if (
    !str_contains($unavailableVehicle, 'aria-label="Fil d’Ariane"')
    || !str_contains($unavailableVehicle, 'Renault Clio')
    || !str_contains($unavailableVehicle, '/images/cars/1.png')
    || !str_contains($unavailableVehicle, '75,00 € / jour')
    || !str_contains($unavailableVehicle, 'Caution : 300,00 €')
    || !str_contains($unavailableVehicle, 'Périodes déjà réservées')
    || !str_contains($unavailableVehicle, $today->modify('-1 day')->format('d/m/Y'))
    || !str_contains($unavailableVehicle, 'GPS')
    || !str_contains($unavailableVehicle, 'Toyota Yaris')
    || !str_contains($unavailableVehicle, 'Ce véhicule est déjà réservé')
    || !str_contains($unavailableVehicle, 'disabled>Réserver</button>')
    || str_contains($unavailableVehicle, 'PRIVATE-1')
    || str_contains($unavailableVehicle, 'private@example.test')
    || str_contains($unavailableVehicle, 'Client privé')
) {
    throw new RuntimeException('La fiche véhicule ne respecte pas son contenu, sa disponibilité ou sa confidentialité.');
}

$_SESSION = [
    'current_user' => [
        'id' => 7,
        'display_name' => 'Gestionnaire test',
        'role' => 'gestionnaire',
    ],
];
ob_start();
$controller->vehicleDetail('2');
$availableVehicle = (string) ob_get_clean();
if (
    !str_contains($availableVehicle, 'href="/commandes/nouveau?product_id=2"')
    || str_contains($availableVehicle, 'disabled>Réserver</button>')
    || !str_contains($availableVehicle, 'href="/voitures/1"')
    || !str_contains($availableVehicle, 'href="/voitures/3"')
    || str_contains($availableVehicle, 'href="/voitures/4"')
) {
    throw new RuntimeException('La réservation ou la sélection des voitures similaires est incorrecte.');
}

$_SESSION = [];
ob_start();
$controller->vehicleDetail('3');
$maintenanceVehicle = (string) ob_get_clean();
if (
    !str_contains($maintenanceVehicle, 'Ce véhicule est en maintenance.')
    || !str_contains($maintenanceVehicle, 'disabled>Réserver</button>')
) {
    throw new RuntimeException('Un véhicule en maintenance peut être réservé.');
}

ob_start();
$controller->vehicleDetail('999');
$notFound = (string) ob_get_clean();
if (\Flight::response()->status() !== 404 || !str_contains($notFound, 'Page introuvable')) {
    throw new RuntimeException('Un identifiant de véhicule inexistant ne renvoie pas une erreur 404.');
}

echo "Fiche véhicule, disponibilité, confidentialité et 404 validés.\n";
