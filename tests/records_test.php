<?php

declare(strict_types=1);

use Vroum\Repositories\RecordRepository;
use Vroum\Repositories\UserRepository;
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
if ($userA === null || $userB === null) {
    throw new RuntimeException('Les utilisateurs de test ne sont pas disponibles.');
}

$service = new RecordService(new RecordRepository($pdo));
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
    'price_per_day' => '89.99',
    'deposit_amount' => '300.00',
    'status' => 'disponible',
    'plate_number' => 'AB-123-CD',
    'description' => '',
];
$productId = $service->create('products', $vehicle, $userA);

$orderId = $service->create('orders', [
    'customer_id' => (string) $customerId,
    'pickup_date' => '2027-01-01',
    'return_date' => '2027-01-03',
    'pickup_location' => 'Agence centrale',
    'return_location' => 'Agence centrale',
    'product_id' => [(string) $productId, (string) $productId, ''],
    'quantity' => ['1', '2', ''],
], $userA);
$order = $service->find('orders', $orderId, $userA);
if (
    $order === null
    || (int) $order['total_cents'] !== 26997
    || count($order['lines']) !== 1
    || (int) $order['lines'][0]['quantity'] !== 3
    || (int) $order['lines'][0]['unit_price_cents'] !== 8999
) {
    throw new RuntimeException('Le total et les lignes de commande ne sont pas calculés correctement.');
}
if ($service->find('orders', $orderId, $userB) !== null) {
    throw new RuntimeException('Un utilisateur peut consulter la commande d’un autre utilisateur.');
}
if ($service->list('customers', [], $userB) !== []) {
    throw new RuntimeException('Un utilisateur peut consulter les clients d’un autre utilisateur.');
}
if ($service->dashboard($userA)['summary']['order_count'] !== 1) {
    throw new RuntimeException('Le tableau de bord ne compte pas les commandes du propriétaire.');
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

$service->update('orders', $orderId, ['status' => 'confirmee'], $userA);
$updated = $service->find('orders', $orderId, $userA);
if ($updated === null || $updated['status'] !== 'confirmee') {
    throw new RuntimeException('La mise à jour du statut de commande a échoué.');
}
if (!$service->update('customers', $customerId, [
    'name' => 'Garage A modifié',
    'email' => 'contact@garage-a.example.test',
    'phone' => '',
    'address' => '',
], $userA)) {
    throw new RuntimeException('La modification du client par son propriétaire a échoué.');
}
if (!$service->softDelete('customers', $customerId, $userA)) {
    throw new RuntimeException('La suppression logique du client par son propriétaire a échoué.');
}
if (
    $service->find('orders', $orderId, $userA) !== null
    || $service->dashboard($userA)['summary']['order_count'] !== 0
) {
    throw new RuntimeException('Une commande dont le client est dans la corbeille reste visible.');
}
if ($service->restore('customers', $customerId, $userB)) {
    throw new RuntimeException('Un utilisateur peut restaurer le client d’un autre utilisateur.');
}
if (!$service->restore('customers', $customerId, $userA)) {
    throw new RuntimeException('La restauration du client par son propriétaire a échoué.');
}

try {
    $invalidVehicle = $vehicle;
    $invalidVehicle['plate_number'] = 'AB-124-CD';
    $invalidVehicle['price_per_day'] = '-1.00';
    $service->create('products', $invalidVehicle, $userA);
    throw new RuntimeException('Un prix négatif a été accepté.');
} catch (InvalidArgumentException) {
}

try {
    $invalidRental = [
        'customer_id' => (string) $customerId,
        'pickup_date' => '2027-01-03',
        'return_date' => '2027-01-03',
        'pickup_location' => 'Agence centrale',
        'return_location' => 'Agence centrale',
        'product_id' => [(string) $productId],
        'quantity' => ['1'],
    ];
    $service->create('orders', $invalidRental, $userA);
    throw new RuntimeException('Une réservation avec des dates identiques a été acceptée.');
} catch (InvalidArgumentException) {
}

echo "Tests des clients, produits et commandes réussis.\n";
