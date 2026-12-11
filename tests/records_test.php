<?php

declare(strict_types=1);

use Vroum\Repositories\RecordRepository;
use Vroum\Repositories\UserRepository;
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
$pdo->exec("INSERT OR IGNORE INTO category (name) VALUES ('Citadine')");

$users = new UserRepository($pdo);
$hash = password_hash('strong-test-password', PASSWORD_DEFAULT);
$users->create('Utilisateur A', 'user-a@example.test', $hash);
$users->create('Utilisateur B', 'user-b@example.test', $hash);
$userA = $users->findByEmail('user-a@example.test');
$userB = $users->findByEmail('user-b@example.test');
$users->create('Gestionnaire', 'manager@example.test', $hash);
$manager = $users->findByEmail('manager@example.test');
if ($manager === null || !$users->updateRole((int) $manager['id'], 'gestionnaire')) {
    throw new RuntimeException('Le gestionnaire de test n’est pas disponible.');
}
$manager = $users->findByEmail('manager@example.test');
if ($userA === null || $userB === null) {
    throw new RuntimeException('Les utilisateurs de test ne sont pas disponibles.');
}

$service = new RecordService(new RecordRepository($pdo), new AvailabilityService($pdo));
$customerId = $service->create('customers', [
    'name' => 'Garage A',
    'email' => 'contact@garage-a.example.test',
    'phone' => '',
    'address' => '',
], $userA);
$vehicle = [
    'category_id' => '1',
    'brand' => 'Toyota',
    'model' => 'Yaris',
    'year' => '2023',
    'seats' => '5',
    'transmission' => 'manuelle',
    'fuel' => 'essence',
    'doors' => '5',
    'luggage' => '2',
    'air_conditioning' => '1',
    'price_per_day' => '8999',
    'deposit_amount' => '30000',
    'status' => 'disponible',
    'plate_number' => 'AB-123-CD',
    'description' => '',
];
$productId = $service->create('products', $vehicle, $userA);

$startDate = new DateTimeImmutable('today', new DateTimeZone('UTC'));
$pickupDate = $startDate->modify('+10 days')->format('Y-m-d');
$returnDate = $startDate->modify('+13 days')->format('Y-m-d');
$customerA = $service->customerForUser((int) $userA['id']);
$customerB = $service->customerForUser((int) $userB['id']);
$rentalOptions = [];
foreach ($service->rentalOptions() as $option) {
    $rentalOptions[$option['name']] = (int) $option['id'];
}
if ($customerA === null || $customerB === null || !isset(
    $rentalOptions['GPS'],
    $rentalOptions['Conducteur supplémentaire']
)) {
    throw new RuntimeException('Les fiches client ou options de location de test sont absentes.');
}

$reservationInput = [
    'customer_id' => (string) $customerB['id'],
    'pickup_date' => $pickupDate,
    'return_date' => $returnDate,
    'pickup_location' => 'Agence centrale',
    'return_location' => 'Agence centrale',
    'product_id' => [(string) $productId],
    'option_ids' => [[
        (string) $rentalOptions['GPS'],
        (string) $rentalOptions['Conducteur supplémentaire'],
    ]],
    'idempotency_key' => str_repeat('a', 64),
];
$orderId = $service->create('orders', $reservationInput, $userA);
$retryOrderId = $service->create('orders', $reservationInput, $userA);
if ($retryOrderId !== $orderId || (int) $pdo->query('SELECT COUNT(*) FROM "order"')->fetchColumn() !== 1) {
    throw new RuntimeException('Le même jeton idempotent a créé une deuxième réservation.');
}
$order = $service->find('orders', $orderId, $userA);
$savedCustomerId = (int) $pdo->query(
    'SELECT customer_id FROM "order" WHERE id = ' . $orderId
)->fetchColumn();
if (
    $order === null
    || (int) $order['total_ariary'] !== 126997
    || $savedCustomerId !== (int) $customerA['id']
    || count($order['lines']) !== 1
    || (int) $order['lines'][0]['quantity'] !== 1
    || (int) $order['lines'][0]['unit_price_ariary'] !== 8999
    || (int) $order['lines'][0]['options_total_ariary'] !== 100000
) {
    throw new RuntimeException('Le total de trois jours, les options ou le client de réservation sont incorrects.');
}
if ($service->find('orders', $orderId, $userB) !== null) {
    throw new RuntimeException('Un utilisateur peut consulter la commande d’un autre utilisateur.');
}
$customersForB = $service->list('customers', [], $userB);
if (count($customersForB) !== 1 || (int) $customersForB[0]['id'] !== (int) $customerB['id']) {
    throw new RuntimeException('Un utilisateur peut consulter les clients d’un autre utilisateur.');
}
if ($service->dashboard($userA)['summary']['order_count'] !== 1) {
    throw new RuntimeException('Le tableau de bord ne compte pas les réservations du propriétaire.');
}

try {
    $service->create('orders', [
        'customer_id' => (string) $customerId,
        'pickup_date' => (new DateTimeImmutable($pickupDate))->modify('+1 day')->format('Y-m-d'),
        'return_date' => (new DateTimeImmutable($pickupDate))->modify('+2 days')->format('Y-m-d'),
        'pickup_location' => 'Agence centrale',
        'return_location' => 'Agence centrale',
        'product_id' => [(string) $productId],
    ], $userA);
    throw new RuntimeException('Une réservation chevauchant une réservation existante a été acceptée.');
} catch (InvalidArgumentException $exception) {
    if ($exception->getMessage() !== "Cette voiture n'est plus disponible sur ces dates") {
        throw $exception;
    }
}

try {
    $service->create('orders', [
        'customer_id' => (string) $customerId,
        'pickup_date' => $pickupDate,
        'return_date' => $returnDate,
        'pickup_location' => 'Agence centrale',
        'return_location' => 'Agence centrale',
        'product_id' => [(string) $productId, (string) $productId],
    ], $userA);
    throw new RuntimeException('Une voiture dupliquée dans une réservation a été acceptée.');
} catch (InvalidArgumentException $exception) {
    if (!str_contains($exception->getMessage(), 'qu’une seule fois')) {
        throw $exception;
    }
}

try {
    $service->create('orders', [
        'customer_id' => (string) $customerId,
        'pickup_date' => (new DateTimeImmutable('today', new DateTimeZone('UTC')))
            ->modify('-1 day')
            ->format('Y-m-d'),
        'return_date' => $pickupDate,
        'pickup_location' => 'Agence centrale',
        'return_location' => 'Agence centrale',
        'product_id' => [(string) $productId],
    ], $userA);
    throw new RuntimeException('Une réservation avec une date de départ passée a été acceptée.');
} catch (InvalidArgumentException $exception) {
    if (!str_contains($exception->getMessage(), 'antérieure à aujourd’hui')) {
        throw $exception;
    }
}

$orderLineId = (int) $pdo->query(
    'SELECT id FROM order_line WHERE order_id = ' . $orderId
)->fetchColumn();
$pdo->prepare('UPDATE "order" SET return_date = :return_date WHERE id = :id')->execute([
    ':return_date' => (new DateTimeImmutable($returnDate))->modify('+1 day')->format('Y-m-d'),
    ':id' => $orderId,
]);
if ((int) $pdo->query('SELECT total_ariary FROM "order" WHERE id = ' . $orderId)->fetchColumn() !== 155996) {
    throw new RuntimeException('Le total n’a pas été recalculé après une modification de durée.');
}
$pdo->prepare('UPDATE "order" SET return_date = :return_date WHERE id = :id')->execute([
    ':return_date' => $returnDate,
    ':id' => $orderId,
]);
$pdo->prepare(
    'DELETE FROM order_line_rental_option
     WHERE order_line_id = :line_id AND rental_option_id = :option_id'
)->execute([':line_id' => $orderLineId, ':option_id' => $rentalOptions['GPS']]);
if ((int) $pdo->query('SELECT total_ariary FROM "order" WHERE id = ' . $orderId)->fetchColumn() !== 66997) {
    throw new RuntimeException('Le total n’a pas été recalculé après le retrait d’une option.');
}
$pdo->prepare(
    'INSERT INTO order_line_rental_option (order_line_id, rental_option_id)
     VALUES (:line_id, :option_id)'
)->execute([':line_id' => $orderLineId, ':option_id' => $rentalOptions['GPS']]);
if ((int) $pdo->query('SELECT total_ariary FROM "order" WHERE id = ' . $orderId)->fetchColumn() !== 126997) {
    throw new RuntimeException('Le total n’a pas été recalculé après l’ajout d’une option.');
}

if ($service->softDelete('customers', $customerId, $userB)) {
    throw new RuntimeException('Un utilisateur peut supprimer le client d’un autre utilisateur.');
}
if (!$service->softDelete('orders', $orderId, $userA)) {
    throw new RuntimeException('La suppression logique de la commande a échoué.');
}
if ($service->find('orders', $orderId, $userA) !== null || count($service->trash($userA)) !== 1) {
    throw new RuntimeException('La commande supprimée est toujours visible ou absente de la corbeille.');
}
if (!$service->restore('orders', $orderId, $userA) || $service->find('orders', $orderId, $userA) === null) {
    throw new RuntimeException('La restauration de la commande a échoué.');
}

try {
    $service->update('orders', $orderId, ['status' => 'confirmee'], $userA);
    throw new RuntimeException('Le changement de statut par un client aurait dû être refusé.');
} catch (\Vroum\Support\ForbiddenStatusChangeException) {
    // Refus attendu.
}
$updated = $service->find('orders', $orderId, $userA);
if ($updated === null || $updated['status'] !== 'en_attente') {
    throw new RuntimeException('Un client a pu changer lui-même le statut de sa réservation.');
}
$service->update('orders', $orderId, ['status' => 'confirmee'], $manager);
$updated = $service->find('orders', $orderId, $manager);
if ($updated === null || $updated['status'] !== 'confirmee') {
    throw new RuntimeException('La mise à jour du statut de commande par un gestionnaire a échoué.');
}
if (!$service->update('customers', (int) $customerA['id'], [
    'name' => 'Garage A modifié',
    'email' => 'contact@garage-a.example.test',
    'phone' => '',
    'address' => '',
], $userA)) {
    throw new RuntimeException('La modification du client par son propriétaire a échoué.');
}
if (!$service->softDelete('customers', (int) $customerA['id'], $userA)) {
    throw new RuntimeException('La suppression logique du client par son propriétaire a échoué.');
}
if (
    $service->find('orders', $orderId, $userA) !== null
    || $service->dashboard($userA)['summary']['order_count'] !== 0
) {
    throw new RuntimeException('Une commande dont le client est dans la corbeille reste visible.');
}
if ($service->restore('customers', (int) $customerA['id'], $userB)) {
    throw new RuntimeException('Un utilisateur peut restaurer le client d’un autre utilisateur.');
}
if (!$service->restore('customers', (int) $customerA['id'], $userA)) {
    throw new RuntimeException('La restauration du client par son propriétaire a échoué.');
}

try {
    $invalidVehicle = $vehicle;
    $invalidVehicle['plate_number'] = 'AB-124-CD';
    $invalidVehicle['price_per_day'] = '-1';
    $service->create('products', $invalidVehicle, $userA);
    throw new RuntimeException('Un prix négatif a été accepté.');
} catch (InvalidArgumentException) {
}

try {
    $invalidRental = [
        'customer_id' => (string) $customerId,
        'pickup_date' => $pickupDate,
        'return_date' => $pickupDate,
        'pickup_location' => 'Agence centrale',
        'return_location' => 'Agence centrale',
        'product_id' => [(string) $productId],
    ];
    $service->create('orders', $invalidRental, $userA);
    throw new RuntimeException('Une réservation avec des dates identiques a été acceptée.');
} catch (InvalidArgumentException) {
}

echo "Tests des clients, produits et réservations réussis.\n";
