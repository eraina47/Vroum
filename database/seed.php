<?php

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'cli_bootstrap.php';

load_project_environment();
$seedPassword = getenv('VROUM_SEED_PASSWORD');
if ($seedPassword === false || $seedPassword === '') {
    throw new RuntimeException('Définissez VROUM_SEED_PASSWORD dans .env avant de lancer le seeder.');
}

$pdo = connect_database();
$passwordAlgorithm = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
$passwordOptions = defined('PASSWORD_ARGON2ID') ? [] : ['cost' => 12];
$passwordHash = password_hash($seedPassword, $passwordAlgorithm, $passwordOptions);
if ($passwordHash === false) {
    throw new RuntimeException('Impossible de hacher le mot de passe de démonstration.');
}

$users = [
    ['name' => 'Administrateur de démonstration', 'email' => 'admin@example.test', 'role' => 'administrateur'],
    ['name' => 'Gestionnaire de démonstration', 'email' => 'manager@example.test', 'role' => 'gestionnaire'],
    ['name' => 'Visiteur de démonstration', 'email' => 'visitor@example.test', 'role' => 'visiteur'],
];

$customers = [
    ['name' => 'Atelier du Centre', 'email' => 'contact@atelier-centre.example.test', 'phone' => '0100000001', 'address' => '12 rue Centrale'],
    ['name' => 'Garage des Lilas', 'email' => 'contact@garage-lilas.example.test', 'phone' => '0100000002', 'address' => '8 avenue des Lilas'],
    ['name' => 'Maison Horizon', 'email' => 'contact@maison-horizon.example.test', 'phone' => '0100000003', 'address' => '4 place de la Gare'],
    ['name' => 'Studio Rivage', 'email' => 'contact@studio-rivage.example.test', 'phone' => '0100000004', 'address' => '29 boulevard du Port'],
    ['name' => 'Comptoir Nord', 'email' => 'contact@comptoir-nord.example.test', 'phone' => '0100000005', 'address' => '3 rue du Marché'],
];

$categories = [
    ['name' => 'Entretien', 'description' => 'Prestations et produits d’entretien.'],
    ['name' => 'Pièces', 'description' => 'Pièces et accessoires.'],
    ['name' => 'Services', 'description' => 'Prestations de service.'],
];

$products = [
    ['sku' => 'DEMO-ENT-001', 'category' => 'Entretien', 'name' => 'Forfait entretien standard', 'price_cents' => 8900],
    ['sku' => 'DEMO-ENT-002', 'category' => 'Entretien', 'name' => 'Forfait entretien complet', 'price_cents' => 15900],
    ['sku' => 'DEMO-PCE-001', 'category' => 'Pièces', 'name' => 'Kit de filtres', 'price_cents' => 4250],
    ['sku' => 'DEMO-PCE-002', 'category' => 'Pièces', 'name' => 'Jeu de balais', 'price_cents' => 2790],
    ['sku' => 'DEMO-SRV-001', 'category' => 'Services', 'name' => 'Diagnostic', 'price_cents' => 3500],
];

$customerOrderLines = [
    [
        'reference' => 'DEMO-0001',
        'customer_email' => 'contact@atelier-centre.example.test',
        'status' => 'delivered',
        'days_ago' => 12,
        'lines' => [['sku' => 'DEMO-ENT-001', 'quantity' => 1], ['sku' => 'DEMO-PCE-001', 'quantity' => 2]],
    ],
    [
        'reference' => 'DEMO-0002',
        'customer_email' => 'contact@garage-lilas.example.test',
        'status' => 'processing',
        'days_ago' => 3,
        'lines' => [['sku' => 'DEMO-ENT-002', 'quantity' => 1]],
    ],
    [
        'reference' => 'DEMO-0003',
        'customer_email' => 'contact@studio-rivage.example.test',
        'status' => 'pending',
        'days_ago' => 0,
        'lines' => [['sku' => 'DEMO-SRV-001', 'quantity' => 1], ['sku' => 'DEMO-PCE-002', 'quantity' => 1]],
    ],
];

$pdo->beginTransaction();

$insertUser = $pdo->prepare(
    'INSERT INTO "user" (display_name, email, password_hash, role)
     VALUES (:display_name, :email, :password_hash, :role)
     ON CONFLICT (email) DO NOTHING'
);
foreach ($users as $user) {
    $insertUser->execute([
        ':display_name' => $user['name'],
        ':email' => $user['email'],
        ':password_hash' => $passwordHash,
        ':role' => $user['role'],
    ]);
}

$findCustomer = $pdo->prepare('SELECT id FROM customer WHERE email = :email LIMIT 1');
$insertCustomer = $pdo->prepare(
    'INSERT INTO customer (name, email, phone, address)
     VALUES (:name, :email, :phone, :address)'
);
$customerIds = [];
foreach ($customers as $customer) {
    $findCustomer->execute([':email' => $customer['email']]);
    $customerId = $findCustomer->fetchColumn();
    if ($customerId === false) {
        $insertCustomer->execute([
            ':name' => $customer['name'],
            ':email' => $customer['email'],
            ':phone' => $customer['phone'],
            ':address' => $customer['address'],
        ]);
        $customerId = $pdo->lastInsertId();
    }
    $customerIds[$customer['email']] = (int) $customerId;
}

$insertCategory = $pdo->prepare(
    'INSERT INTO category (name, description)
     VALUES (:name, :description)
     ON CONFLICT (name) DO NOTHING'
);
$findCategory = $pdo->prepare('SELECT id FROM category WHERE name = :name LIMIT 1');
$categoryIds = [];
foreach ($categories as $category) {
    $insertCategory->execute([
        ':name' => $category['name'],
        ':description' => $category['description'],
    ]);
    $findCategory->execute([':name' => $category['name']]);
    $categoryIds[$category['name']] = (int) $findCategory->fetchColumn();
}

$insertProduct = $pdo->prepare(
    'INSERT INTO product (category_id, sku, name, price_cents)
     VALUES (:category_id, :sku, :name, :price_cents)
     ON CONFLICT (sku) DO NOTHING'
);
$findProduct = $pdo->prepare(
    'SELECT id, name, price_cents FROM product WHERE sku = :sku LIMIT 1'
);
$productDetails = [];
foreach ($products as $product) {
    $insertProduct->execute([
        ':category_id' => $categoryIds[$product['category']],
        ':sku' => $product['sku'],
        ':name' => $product['name'],
        ':price_cents' => $product['price_cents'],
    ]);
    $findProduct->execute([':sku' => $product['sku']]);
    $productDetails[$product['sku']] = $findProduct->fetch();
}

$insertOrder = $pdo->prepare(
    'INSERT INTO "order" (reference, customer_id, status, ordered_at)
     VALUES (:reference, :customer_id, :status, :ordered_at)
     ON CONFLICT (reference) DO NOTHING'
);
$insertOrderLine = $pdo->prepare(
    'INSERT INTO order_line
        (order_id, product_id, product_name_snapshot, quantity, unit_price_cents)
     VALUES (:order_id, :product_id, :product_name_snapshot, :quantity, :unit_price_cents)'
);
$utc = new DateTimeZone('UTC');
$now = new DateTimeImmutable('now', $utc);
foreach ($customerOrderLines as $orderData) {
    $orderedAt = $now->modify('-' . $orderData['days_ago'] . ' days')->format('Y-m-d\TH:i:s.v\Z');
    $insertOrder->execute([
        ':reference' => $orderData['reference'],
        ':customer_id' => $customerIds[$orderData['customer_email']],
        ':status' => $orderData['status'],
        ':ordered_at' => $orderedAt,
    ]);
    if ($insertOrder->rowCount() === 0) {
        continue;
    }

    $orderId = (int) $pdo->lastInsertId();
    foreach ($orderData['lines'] as $line) {
        $product = $productDetails[$line['sku']];
        $insertOrderLine->execute([
            ':order_id' => $orderId,
            ':product_id' => $product['id'],
            ':product_name_snapshot' => $product['name'],
            ':quantity' => $line['quantity'],
            ':unit_price_cents' => $product['price_cents'],
        ]);
    }
}

$pdo->commit();

echo "Données de démonstration prêtes. Aucun mot de passe ni hash n'a été affiché.\n";
