<?php

declare(strict_types=1);

use Vroum\Repositories\RecordRepository;
use Vroum\Support\RecordListUrl;

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$schema = file_get_contents(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql');
if ($schema === false) {
    throw new RuntimeException('Impossible de lire database/schema.sql.');
}
$pdo->exec($schema);

$customerInsert = $pdo->prepare(
    'INSERT INTO customer (name, email, phone, address) VALUES (:name, :email, :phone, :address)'
);
for ($index = 1; $index <= 30; $index++) {
    $customerInsert->execute([
        ':name' => sprintf('Client %03d', $index),
        ':email' => sprintf('client-%03d@example.test', $index),
        ':phone' => '',
        ':address' => '',
    ]);
}
$customerId = (int) $pdo->query('SELECT id FROM customer ORDER BY id LIMIT 1')->fetchColumn();
$repository = new RecordRepository($pdo);

$page = $repository->listRecordsPage(
    'customers',
    ['sort' => 'name; DROP TABLE customer', 'direction' => 'asc'],
    null,
    false,
    2
);
if (
    $page['total'] !== 30
    || $page['page'] !== 2
    || $page['pages'] !== 2
    || count($page['records']) !== 5
    || $page['records'][0]['name'] !== 'Client 026'
) {
    throw new RuntimeException('Le tri blanc ou la pagination des clients est incorrect.');
}

$productInsert = $pdo->prepare(
    'INSERT INTO product (category_id, brand, model, price_per_day, plate_number, status)
     VALUES (1, :brand, :model, 1000, :plate_number, :status)'
);
foreach ([
    ['Toyota', 'Yaris', 'AB-001-CD', 'disponible'],
    ['Toyota', 'Corolla', 'AB-002-CD', 'maintenance'],
] as [$brand, $model, $plate, $status]) {
    $productInsert->execute([
        ':brand' => $brand,
        ':model' => $model,
        ':plate_number' => $plate,
        ':status' => $status,
    ]);
}
$products = $repository->listRecordsPage('products', ['status' => 'maintenance']);
if ($products['total'] !== 1 || $products['records'][0]['model'] !== 'Corolla') {
    throw new RuntimeException('Le filtre de statut des véhicules est incorrect.');
}

$orderInsert = $pdo->prepare(
    'INSERT INTO "order" (
        reference, customer_id, status, pickup_date, return_date, pickup_location,
        return_location, ordered_at, total_ariary
    ) VALUES (
        :reference, :customer_id, :status, :pickup_date, :return_date, :pickup_location,
        :return_location, :ordered_at, :total_ariary
    )'
);
foreach ([
    ['DATE-001', 'en_attente', '2025-01-01T23:59:59Z'],
    ['DATE-002', 'confirmee', '2025-01-02T00:00:00Z'],
] as [$reference, $status, $orderedAt]) {
    $orderInsert->execute([
        ':reference' => $reference,
        ':customer_id' => $customerId,
        ':status' => $status,
        ':pickup_date' => '2025-01-03',
        ':return_date' => '2025-01-05',
        ':pickup_location' => 'Agence',
        ':return_location' => 'Agence',
        ':ordered_at' => $orderedAt,
        ':total_ariary' => 10000,
    ]);
}
$orders = $repository->listRecordsPage('orders', [
    'from' => '2025-01-01',
    'to' => '2025-01-01',
    'status' => 'en_attente',
]);
if ($orders['total'] !== 1 || $orders['records'][0]['reference'] !== 'DATE-001') {
    throw new RuntimeException('Les bornes de date inclusives de la liste de réservations sont incorrectes.');
}

$returnUrl = RecordListUrl::detailUrl(
    'orders',
    42,
    ['page' => '2', 'status' => 'confirmee', 'unexpected' => 'ignored'],
    '/commandes/historique'
);
parse_str((string) parse_url($returnUrl, PHP_URL_QUERY), $detailParameters);
$backUrl = RecordListUrl::fromReturn('orders', $detailParameters['return'] ?? null);
if ($backUrl !== '/commandes/historique?status=confirmee&page=2') {
    throw new RuntimeException('Le retour au journal des réservations ne conserve pas ses filtres autorisés.');
}
if (RecordListUrl::fromReturn('customers', 'https://example.test/clients?page=2') !== '/clients') {
    throw new RuntimeException('Une URL de retour externe n’a pas été rejetée.');
}

echo "Tests des listes réussis.\n";
