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
    ['name' => 'Citadine', 'description' => 'Véhicules compacts adaptés aux déplacements urbains.'],
    ['name' => 'Berline', 'description' => 'Véhicules confortables pour les trajets quotidiens et longs.'],
    ['name' => 'SUV', 'description' => 'Véhicules polyvalents et spacieux.'],
    ['name' => '4x4', 'description' => 'Véhicules à quatre roues motrices.'],
    ['name' => 'Minibus', 'description' => 'Véhicules avec plusieurs places passagers.'],
    ['name' => 'Utilitaire', 'description' => 'Véhicules adaptés au transport de matériel.'],
];

$products = [
    [
        'plate_number' => 'DEMO-AA-001', 'category' => 'Citadine', 'brand' => 'Renault',
        'model' => 'Clio', 'year' => 2023, 'seats' => 5, 'transmission' => 'manuelle',
        'fuel' => 'essence', 'doors' => 5, 'luggage' => 2, 'air_conditioning' => 1,
        'price_per_day' => 4900, 'deposit_amount' => 30000, 'description' => 'Citadine compacte.',
    ],
    [
        'plate_number' => 'DEMO-BB-002', 'category' => 'Berline', 'brand' => 'Peugeot',
        'model' => '508', 'year' => 2022, 'seats' => 5, 'transmission' => 'automatique',
        'fuel' => 'hybride', 'doors' => 5, 'luggage' => 3, 'air_conditioning' => 1,
        'price_per_day' => 7900, 'deposit_amount' => 50000, 'description' => 'Berline confortable.',
    ],
    [
        'plate_number' => 'DEMO-CC-003', 'category' => 'SUV', 'brand' => 'Toyota',
        'model' => 'RAV4', 'year' => 2024, 'seats' => 5, 'transmission' => 'automatique',
        'fuel' => 'hybride', 'doors' => 5, 'luggage' => 4, 'air_conditioning' => 1,
        'price_per_day' => 9900, 'deposit_amount' => 60000, 'description' => 'SUV polyvalent.',
    ],
    [
        'plate_number' => 'DEMO-DD-004', 'category' => '4x4', 'brand' => 'Dacia',
        'model' => 'Duster', 'year' => 2021, 'seats' => 5, 'transmission' => 'manuelle',
        'fuel' => 'diesel', 'doors' => 5, 'luggage' => 4, 'air_conditioning' => 1,
        'price_per_day' => 8500, 'deposit_amount' => 50000, 'description' => 'Véhicule tout-terrain.',
    ],
    [
        'plate_number' => 'DEMO-EE-005', 'category' => 'Minibus', 'brand' => 'Citroën',
        'model' => 'SpaceTourer', 'year' => 2022, 'seats' => 8, 'transmission' => 'manuelle',
        'fuel' => 'diesel', 'doors' => 5, 'luggage' => 6, 'air_conditioning' => 1,
        'price_per_day' => 12900, 'deposit_amount' => 80000, 'description' => 'Minibus huit places.',
    ],
    [
        'plate_number' => 'DEMO-FF-006', 'category' => 'Utilitaire', 'brand' => 'Renault',
        'model' => 'Trafic', 'year' => 2020, 'seats' => 3, 'transmission' => 'manuelle',
        'fuel' => 'diesel', 'doors' => 4, 'luggage' => 10, 'air_conditioning' => 1,
        'price_per_day' => 10900, 'deposit_amount' => 70000, 'description' => 'Utilitaire grand volume.',
    ],
];

$customerOrderLines = [
    [
        'reference' => 'DEMO-0001',
        'customer_email' => 'contact@atelier-centre.example.test',
        'status' => 'terminee',
        'days_ago' => 12,
        'lines' => [['plate_number' => 'DEMO-AA-001', 'quantity' => 1]],
    ],
    [
        'reference' => 'DEMO-0002',
        'customer_email' => 'contact@garage-lilas.example.test',
        'status' => 'en_cours',
        'days_ago' => 3,
        'lines' => [['plate_number' => 'DEMO-BB-002', 'quantity' => 1]],
    ],
    [
        'reference' => 'DEMO-0003',
        'customer_email' => 'contact@studio-rivage.example.test',
        'status' => 'en_attente',
        'days_ago' => 0,
        'lines' => [['plate_number' => 'DEMO-CC-003', 'quantity' => 1]],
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
    'INSERT INTO product
        (category_id, brand, model, year, seats, transmission, fuel, doors, luggage,
         air_conditioning, price_per_day, deposit_amount, status, plate_number, description)
     VALUES
        (:category_id, :brand, :model, :year, :seats, :transmission, :fuel, :doors, :luggage,
         :air_conditioning, :price_per_day, :deposit_amount, \'disponible\', :plate_number, :description)
     ON CONFLICT (plate_number) DO NOTHING'
);
$findProduct = $pdo->prepare(
    'SELECT id, brand, model, price_per_day FROM product WHERE plate_number = :plate_number LIMIT 1'
);
$productDetails = [];
foreach ($products as $product) {
    $insertProduct->execute([
        ':category_id' => $categoryIds[$product['category']],
        ':brand' => $product['brand'],
        ':model' => $product['model'],
        ':year' => $product['year'],
        ':seats' => $product['seats'],
        ':transmission' => $product['transmission'],
        ':fuel' => $product['fuel'],
        ':doors' => $product['doors'],
        ':luggage' => $product['luggage'],
        ':air_conditioning' => $product['air_conditioning'],
        ':price_per_day' => $product['price_per_day'],
        ':deposit_amount' => $product['deposit_amount'],
        ':plate_number' => $product['plate_number'],
        ':description' => $product['description'],
    ]);
    $findProduct->execute([':plate_number' => $product['plate_number']]);
    $productDetails[$product['plate_number']] = $findProduct->fetch();
}

$insertOrder = $pdo->prepare(
    'INSERT INTO "order"
        (reference, customer_id, status, pickup_date, return_date, pickup_location,
         return_location, ordered_at)
     VALUES (:reference, :customer_id, :status, :pickup_date, :return_date, :pickup_location,
             :return_location, :ordered_at)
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
    $pickupDate = $now->modify('-' . $orderData['days_ago'] . ' days');
    $insertOrder->execute([
        ':reference' => $orderData['reference'],
        ':customer_id' => $customerIds[$orderData['customer_email']],
        ':status' => $orderData['status'],
        ':pickup_date' => $pickupDate->format('Y-m-d'),
        ':return_date' => $pickupDate->modify('+1 day')->format('Y-m-d'),
        ':pickup_location' => 'Agence centrale',
        ':return_location' => 'Agence centrale',
        ':ordered_at' => $orderedAt,
    ]);
    if ($insertOrder->rowCount() === 0) {
        continue;
    }

    $orderId = (int) $pdo->lastInsertId();
    foreach ($orderData['lines'] as $line) {
        $product = $productDetails[$line['plate_number']];
        $insertOrderLine->execute([
            ':order_id' => $orderId,
            ':product_id' => $product['id'],
            ':product_name_snapshot' => $product['brand'] . ' ' . $product['model'],
            ':quantity' => $line['quantity'],
            ':unit_price_cents' => $product['price_per_day'],
        ]);
    }
}

$pdo->commit();

echo "Données de démonstration prêtes. Aucun mot de passe ni hash n'a été affiché.\n";
