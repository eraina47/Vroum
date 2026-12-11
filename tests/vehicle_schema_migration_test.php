<?php

declare(strict_types=1);

$legacy = new PDO('sqlite::memory:');
$legacy->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$legacy->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$legacy->exec('PRAGMA foreign_keys = ON');
$legacy->exec(
    'CREATE TABLE category (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE,
        description TEXT,
        created_at TEXT NOT NULL
    );
    INSERT INTO category (id, name, created_at) VALUES (10, \'Entretien\', \'2025-01-01\');
    CREATE TABLE customer (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL
    );
    INSERT INTO customer (id, name) VALUES (20, \'Client migration\');
    CREATE TABLE product (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        category_id INTEGER NOT NULL REFERENCES category(id),
        sku TEXT NOT NULL UNIQUE,
        name TEXT NOT NULL,
        description TEXT,
        price_cents INTEGER NOT NULL,
        is_active INTEGER NOT NULL DEFAULT 1,
        created_at TEXT NOT NULL,
        supprime_le TEXT
    );
    INSERT INTO product
        (id, category_id, sku, name, description, price_cents, is_active, created_at)
    VALUES (30, 10, \'AB-123-CD\', \'Ancien véhicule\', \'Donnée préservée\', 4599, 1, \'2025-01-02\');
    CREATE TABLE "order" (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        reference TEXT NOT NULL UNIQUE,
        customer_id INTEGER NOT NULL REFERENCES customer(id),
        status TEXT NOT NULL,
        ordered_at TEXT NOT NULL,
        total_cents INTEGER NOT NULL DEFAULT 0,
        supprime_le TEXT,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    );
    INSERT INTO "order"
        (id, reference, customer_id, status, ordered_at, total_cents, created_at, updated_at)
    VALUES (40, \'VRM-TEST\', 20, \'delivered\', \'2025-01-03T10:00:00Z\', 4599, \'2025-01-03\', \'2025-01-03\');
    CREATE TABLE order_line (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        order_id INTEGER NOT NULL REFERENCES "order"(id),
        product_id INTEGER NOT NULL REFERENCES product(id),
        product_name_snapshot TEXT NOT NULL,
        quantity INTEGER NOT NULL,
        unit_price_cents INTEGER NOT NULL,
        created_at TEXT NOT NULL DEFAULT \'2025-01-03\'
    );
    CREATE TRIGGER order_line_total_insert
    AFTER INSERT ON order_line
    BEGIN
        UPDATE "order" SET total_cents = NEW.unit_price_cents * NEW.quantity
        WHERE id = NEW.order_id;
    END;
    CREATE TRIGGER order_line_total_update
    AFTER UPDATE ON order_line
    BEGIN
        UPDATE "order" SET total_cents = NEW.unit_price_cents * NEW.quantity
        WHERE id = NEW.order_id;
    END;
    CREATE TRIGGER order_line_total_delete
    AFTER DELETE ON order_line
    BEGIN
        UPDATE "order" SET total_cents = 0 WHERE id = OLD.order_id;
    END;
    INSERT INTO order_line (order_id, product_id, product_name_snapshot, quantity, unit_price_cents)
    VALUES (40, 30, \'Ancien véhicule\', 1, 4599);
    CREATE VIEW order_totals AS SELECT id FROM "order";'
);

$migration = require dirname(__DIR__) . DIRECTORY_SEPARATOR
    . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR
    . '20261208_vehicle_rentals.php';
$migration($legacy);

$vehicle = $legacy->query(
    'SELECT p.brand, p.model, p.year, p.price_per_day, p.status, p.plate_number,
            p.description, c.name AS category
     FROM product p JOIN category c ON c.id = p.category_id
     WHERE p.id = 30'
)->fetch();
$rental = $legacy->query(
    'SELECT status, pickup_date, return_date, pickup_location, return_location, total_cents
     FROM "order" WHERE id = 40'
)->fetch();
if (
    $vehicle === false
    || $vehicle['brand'] !== 'À compléter'
    || $vehicle['model'] !== 'Ancien véhicule'
    || $vehicle['year'] !== null
    || (int) $vehicle['price_per_day'] !== 4599
    || $vehicle['status'] !== 'disponible'
    || $vehicle['plate_number'] !== 'AB-123-CD'
    || $vehicle['description'] !== 'Donnée préservée'
    || $vehicle['category'] !== 'Citadine'
    || $rental === false
    || $rental['status'] !== 'terminee'
    || $rental['pickup_date'] !== '2025-01-03'
    || $rental['return_date'] !== '2025-01-04'
    || $rental['pickup_location'] !== 'À définir'
    || $rental['return_location'] !== 'À définir'
    || (int) $rental['total_cents'] !== 4599
    || $legacy->query('PRAGMA foreign_key_check')->fetchAll() !== []
) {
    throw new RuntimeException('La migration n’a pas préservé les véhicules ou réservations existants.');
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');
$schema = file_get_contents(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql');
if ($schema === false) {
    throw new RuntimeException('Impossible de lire database/schema.sql.');
}
$pdo->exec($schema);

$categories = $pdo->query('SELECT name FROM category ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
$options = $pdo->query('SELECT name FROM rental_option ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
if (
    $categories !== ['Citadine', 'Berline', 'SUV', '4x4', 'Minibus', 'Utilitaire']
    || $options !== ['GPS', 'Conducteur supplémentaire', 'Chauffeur']
) {
    throw new RuntimeException('Les catégories ou options de location initiales sont incorrectes.');
}

$insertVehicle = $pdo->prepare(
    'INSERT INTO product
        (category_id, brand, model, year, seats, transmission, fuel, doors, luggage,
         air_conditioning, price_per_day, deposit_amount, status, plate_number)
     VALUES (1, :brand, :model, 2024, 5, \'automatique\', :fuel, 5, 3, 1,
             :price, :deposit, :status, :plate)'
);
$insertVehicle->execute([
    ':brand' => 'Toyota',
    ':model' => 'Yaris',
    ':fuel' => 'hybride',
    ':price' => 6500,
    ':deposit' => 30000,
    ':status' => 'disponible',
    ':plate' => 'CD-456-EF',
]);
$vehicleId = (int) $pdo->lastInsertId();

$expectConstraintFailure = static function (callable $operation, string $constraint): void {
    try {
        $operation();
    } catch (PDOException) {
        return;
    }

    throw new RuntimeException('La contrainte ' . $constraint . ' n’a pas été appliquée.');
};
$expectConstraintFailure(
    static function () use ($pdo): void {
        $pdo->exec('INSERT INTO category (name) VALUES (\'Camionnette\')');
    },
    'category'
);
$expectConstraintFailure(
    static function () use ($insertVehicle): void {
        $insertVehicle->execute([
            ':brand' => 'Marque',
            ':model' => 'Modèle',
            ':fuel' => 'gasoil',
            ':price' => 6500,
            ':deposit' => 30000,
            ':status' => 'disponible',
            ':plate' => 'GH-789-IJ',
        ]);
    },
    'fuel'
);
$expectConstraintFailure(
    static function () use ($insertVehicle): void {
        $insertVehicle->execute([
            ':brand' => 'Marque',
            ':model' => 'Modèle',
            ':fuel' => 'diesel',
            ':price' => -1,
            ':deposit' => 30000,
            ':status' => 'disponible',
            ':plate' => 'KL-012-MN',
        ]);
    },
    'non-negative daily price'
);
$expectConstraintFailure(
    static function () use ($insertVehicle): void {
        $insertVehicle->execute([
            ':brand' => 'Marque',
            ':model' => 'Modèle',
            ':fuel' => 'diesel',
            ':price' => 6500,
            ':deposit' => -1,
            ':status' => 'disponible',
            ':plate' => 'ST-678-UV',
        ]);
    },
    'non-negative deposit'
);
$expectConstraintFailure(
    static function () use ($pdo): void {
        $pdo->exec(
            'INSERT INTO product
                (category_id, brand, model, transmission, fuel, price_per_day, deposit_amount, plate_number)
             VALUES (1, \'Marque\', \'Modèle\', \'semi-auto\', \'diesel\', 6500, 0, \'WX-901-YZ\')'
        );
    },
    'transmission'
);
$expectConstraintFailure(
    static function () use ($insertVehicle): void {
        $insertVehicle->execute([
            ':brand' => 'Marque',
            ':model' => 'Modèle',
            ':fuel' => 'diesel',
            ':price' => 6500,
            ':deposit' => 30000,
            ':status' => 'en panne',
            ':plate' => 'OP-345-QR',
        ]);
    },
    'vehicle status'
);
$expectConstraintFailure(
    static function () use ($insertVehicle): void {
        $insertVehicle->execute([
            ':brand' => 'Marque',
            ':model' => 'Modèle',
            ':fuel' => 'diesel',
            ':price' => 6500,
            ':deposit' => 30000,
            ':status' => 'disponible',
            ':plate' => 'CD-456-EF',
        ]);
    },
    'unique plate number'
);

$pdo->exec("INSERT INTO customer (name) VALUES ('Client location')");
$customerId = (int) $pdo->lastInsertId();
$order = $pdo->prepare(
    'INSERT INTO "order"
        (reference, customer_id, status, pickup_date, return_date, pickup_location, return_location)
     VALUES (:reference, :customer_id, :status, :pickup_date, :return_date, :pickup_location, :return_location)'
);
$order->execute([
    ':reference' => 'VRM-NEW',
    ':customer_id' => $customerId,
    ':status' => 'confirmee',
    ':pickup_date' => '2027-01-01',
    ':return_date' => '2027-01-03',
    ':pickup_location' => 'Agence centrale',
    ':return_location' => 'Agence centrale',
]);
$orderId = (int) $pdo->lastInsertId();
$line = $pdo->prepare(
    'INSERT INTO order_line (order_id, product_id, product_name_snapshot, quantity, unit_price_ariary)
     VALUES (:order_id, :product_id, :snapshot, 1, 6500)'
);
$line->execute([':order_id' => $orderId, ':product_id' => $vehicleId, ':snapshot' => 'Toyota Yaris']);
$lineId = (int) $pdo->lastInsertId();
$optionId = (int) $pdo->query("SELECT id FROM rental_option WHERE name = 'GPS'")->fetchColumn();
$pdo->prepare(
    'INSERT INTO order_line_rental_option (order_line_id, rental_option_id) VALUES (:line_id, :option_id)'
)->execute([':line_id' => $lineId, ':option_id' => $optionId]);

$expectConstraintFailure(
    static function () use ($order, $customerId): void {
        $order->execute([
            ':reference' => 'VRM-INVALID-DATE',
            ':customer_id' => $customerId,
            ':status' => 'en_attente',
            ':pickup_date' => '2027-01-03',
            ':return_date' => '2027-01-03',
            ':pickup_location' => 'Agence centrale',
            ':return_location' => 'Agence centrale',
        ]);
    },
    'return date after pickup date'
);
$expectConstraintFailure(
    static function () use ($order, $customerId): void {
        $order->execute([
            ':reference' => 'VRM-INVALID-STATUS',
            ':customer_id' => $customerId,
            ':status' => 'pending',
            ':pickup_date' => '2027-01-01',
            ':return_date' => '2027-01-02',
            ':pickup_location' => 'Agence centrale',
            ':return_location' => 'Agence centrale',
        ]);
    },
    'reservation status'
);
if (
    (int) $pdo->query('SELECT COUNT(*) FROM order_line_rental_option')->fetchColumn() !== 1
    || (int) $pdo->query('SELECT total_ariary FROM "order" WHERE id = ' . $orderId)->fetchColumn() !== 53000
    || $pdo->query('PRAGMA foreign_key_check')->fetchAll() !== []
) {
    throw new RuntimeException('La liaison des options de location ou les clés étrangères sont incorrectes.');
}

echo "Migration et contraintes du schéma de location validées.\n";
