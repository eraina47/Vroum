<?php

declare(strict_types=1);

use Vroum\Repositories\RecordRepository;
use Vroum\Services\AvailabilityService;
use Vroum\Services\RecordService;
use Vroum\Support\View;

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
$vehicleReleaseMigration = require dirname(__DIR__) . DIRECTORY_SEPARATOR
    . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . '20261209_vehicle_release.php';
$vehicleReleaseMigration($pdo);

$pdo->exec(
    "INSERT INTO \"user\" (display_name, email, password_hash)
     VALUES ('Client test', 'release@example.test', 'hash')"
);
$userId = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO customer (name, user_id) VALUES (:name, :user_id)')
    ->execute([':name' => 'Client test', ':user_id' => $userId]);
$customerId = (int) $pdo->lastInsertId();

$createProduct = $pdo->prepare(
    'INSERT INTO product (category_id, brand, model, price_per_day, deposit_amount, status, plate_number)
     VALUES (1, \'Marque\', :model, 5000, 0, \'disponible\', :plate_number)'
);
$productIds = [];
foreach (['A', 'B', 'C'] as $model) {
    $createProduct->execute([':model' => $model, ':plate_number' => 'RELEASE-' . $model]);
    $productIds[$model] = (int) $pdo->lastInsertId();
}

$createOrder = $pdo->prepare(
    'INSERT INTO "order"
        (reference, customer_id, status, pickup_date, return_date, pickup_location, return_location)
     VALUES (:reference, :customer_id, :status, \'2032-01-01\', \'2032-01-05\', \'Agence\', \'Agence\')'
);
$createLine = $pdo->prepare(
    'INSERT INTO order_line (order_id, product_id, product_name_snapshot, quantity, unit_price_ariary)
     VALUES (:order_id, :product_id, :name, 1, 5000)'
);
$createReservation = static function (string $reference, string $status, array $cars) use (
    $pdo,
    $createOrder,
    $createLine,
    $customerId
): int {
    $createOrder->execute([
        ':reference' => $reference,
        ':customer_id' => $customerId,
        ':status' => $status,
    ]);
    $orderId = (int) $pdo->lastInsertId();

    foreach ($cars as $car) {
        $createLine->execute([
            ':order_id' => $orderId,
            ':product_id' => $car['id'],
            ':name' => 'Marque ' . $car['name'],
        ]);
    }

    return $orderId;
};

$multiCarOrderId = $createReservation('RELEASE-MULTI', 'confirmee', [
    ['id' => $productIds['A'], 'name' => 'A'],
    ['id' => $productIds['B'], 'name' => 'B'],
]);
$singleCarOrderId = $createReservation('RELEASE-SINGLE', 'en_attente', [
    ['id' => $productIds['C'], 'name' => 'C'],
]);

$repository = new RecordRepository($pdo);
$availability = new AvailabilityService($pdo);
$service = new RecordService($repository, $availability);
$periodStart = '2033-01-01';
$periodEnd = '2033-01-02';
if (
    $availability->isAvailable($productIds['A'], $periodStart, $periodEnd)
    || $availability->isAvailable($productIds['B'], $periodStart, $periodEnd)
) {
    throw new RuntimeException('Une réservation confirmée ne bloque pas globalement ses voitures.');
}

$filters = [
    'q' => '',
    'category' => '',
    'transmission' => '',
    'fuel' => '',
    'seats' => '',
    'max_budget_ariary' => '',
    'rental_days' => 0,
    'pickup_date' => $periodStart,
    'return_date' => $periodEnd,
    'available_only' => false,
    'sort' => 'name',
];
$catalog = $repository->searchCatalog($filters, 1, true);
$catalogAvailability = [];
foreach ($catalog['products'] as $product) {
    $catalogAvailability[(int) $product['id']] = (bool) $product['is_available_period'];
}
if ($catalogAvailability[$productIds['A']] || $catalogAvailability[$productIds['B']]) {
    throw new RuntimeException('L’accueil affiche comme disponible une voiture déjà réservée.');
}

if ($service->setVehicleAvailability($productIds['A'], true, ['role' => 'gestionnaire']) !== null) {
    throw new RuntimeException('La remise à disposition d’une voiture d’une réservation multiple a échoué.');
}
$multiOrderForCustomer = $repository->find('orders', $multiCarOrderId, $userId);
$releasedLine = $pdo->query(
    'SELECT released_at FROM order_line
     WHERE order_id = ' . $multiCarOrderId . ' AND product_id = ' . $productIds['A']
)->fetchColumn();
$stillReservedLine = $pdo->query(
    'SELECT released_at FROM order_line
     WHERE order_id = ' . $multiCarOrderId . ' AND product_id = ' . $productIds['B']
)->fetchColumn();
if (
    $availability->isAvailable($productIds['A'], $periodStart, $periodEnd) !== true
    || $availability->isAvailable($productIds['B'], $periodStart, $periodEnd) !== false
    || $multiOrderForCustomer === null
    || $multiOrderForCustomer['status'] !== 'confirmee'
    || $releasedLine === false
    || $releasedLine === null
    || $stillReservedLine !== null
) {
    throw new RuntimeException('La libération d’une voiture a modifié les autres voitures de la réservation.');
}

$_SESSION = [
    'current_user' => [
        'id' => $userId,
        'display_name' => 'Client test',
        'role' => 'utilisateur',
    ],
];
ob_start();
View::render('records/show', [
    'title' => 'Détail de la réservation',
    'entity' => 'orders',
    'record' => $multiOrderForCustomer,
    'backUrl' => '/commandes',
]);
$customerOrderHtml = (string) ob_get_clean();
if (
    str_contains($customerOrderHtml, 'Marque A')
    || !str_contains($customerOrderHtml, 'Marque B')
    || str_contains($customerOrderHtml, '/terminer')
) {
    throw new RuntimeException('La réservation client doit afficher les voitures restantes, sans action Terminer.');
}

$_SESSION['current_user']['role'] = 'gestionnaire';
$multiOrderForManager = $repository->find('orders', $multiCarOrderId);
ob_start();
View::render('records/show', [
    'title' => 'Détail de la réservation',
    'entity' => 'orders',
    'record' => $multiOrderForManager,
    'backUrl' => '/commandes',
]);
$managerOrderHtml = (string) ob_get_clean();
if (
    !str_contains($managerOrderHtml, 'Marque A')
    || !str_contains($managerOrderHtml, 'Véhicule libéré')
    || str_contains($managerOrderHtml, '/terminer')
) {
    throw new RuntimeException('La gestion ne voit pas la voiture libérée, ou peut terminer avant « en cours ».');
}

if (
    !$availability->isAvailable($productIds['C'], $periodStart, $periodEnd)
    || !$service->update('orders', $singleCarOrderId, ['status' => 'confirmee'], ['role' => 'gestionnaire'])
    || $availability->isAvailable($productIds['C'], $periodStart, $periodEnd)
) {
    throw new RuntimeException('La confirmation par un gestionnaire ne bloque pas la voiture dans l’accueil.');
}
if ($service->setVehicleAvailability($productIds['C'], true, ['role' => 'gestionnaire']) !== null) {
    throw new RuntimeException('La remise à disposition d’une voiture réservée a échoué.');
}
$customerOrders = $repository->listRecords('orders', [], $userId, false, 1, 25);
if (
    $repository->find('orders', $singleCarOrderId, $userId) !== null
    || $repository->find('orders', $singleCarOrderId) === null
    || count($customerOrders) !== 1
    || (int) $customerOrders[0]['id'] !== $multiCarOrderId
) {
    throw new RuntimeException('Une réservation libérée n’est pas masquée au client ou conservée pour la gestion.');
}

$clientUser = ['id' => $userId, 'role' => 'utilisateur'];
$pdo->prepare('UPDATE product SET status = \'hors_service\' WHERE id = :id')
    ->execute([':id' => $productIds['B']]);
if (
    !$service->changeOrderStatus($multiCarOrderId, 'en_cours', ['role' => 'gestionnaire'])
    || !$service->changeOrderStatus($multiCarOrderId, 'terminee', ['role' => 'gestionnaire'])
    || $availability->isAvailable($productIds['B'], $periodStart, $periodEnd) !== true
    || $pdo->query('SELECT status FROM product WHERE id = ' . $productIds['B'])->fetchColumn() !== 'disponible'
    || $repository->find('orders', $multiCarOrderId, $userId) !== null
) {
    throw new RuntimeException('Terminer une réservation ne la masque pas au client et ne libère pas ses voitures.');
}
$history = $repository->listRecords('orders', ['history' => true], null, false, 1, 25);
if (
    count($history) !== 2
    || !in_array($multiCarOrderId, array_map('intval', array_column($history, 'id')), true)
    || !in_array($singleCarOrderId, array_map('intval', array_column($history, 'id')), true)
) {
    throw new RuntimeException('L’historique de gestion n’inclut pas les réservations terminées.');
}

echo "Tests de libération des véhicules réussis.\n";
