<?php

declare(strict_types=1);

return static function (PDO $pdo): void {
    $tableExists = static function (string $table) use ($pdo): bool {
        $statement = $pdo->prepare(
            'SELECT 1 FROM sqlite_master WHERE type = \'table\' AND name = :name LIMIT 1'
        );
        $statement->execute([':name' => $table]);

        return $statement->fetchColumn() !== false;
    };
    $columns = static function (string $table) use ($pdo, $tableExists): array {
        if (!$tableExists($table)) {
            return [];
        }

        return array_column($pdo->query('PRAGMA table_info("' . $table . '")')->fetchAll(), 'name');
    };

    $productColumns = $columns('product');
    $orderColumns = $columns('order');
    if ($productColumns === [] || $orderColumns === []) {
        return;
    }

    $migrateProducts = !in_array('brand', $productColumns, true);
    $migrateOrders = !in_array('pickup_date', $orderColumns, true)
        || !in_array('return_date', $orderColumns, true)
        || !in_array('pickup_location', $orderColumns, true)
        || !in_array('return_location', $orderColumns, true);
    if (!$migrateProducts && !$migrateOrders) {
        return;
    }
    if ($pdo->inTransaction()) {
        throw new RuntimeException('La migration des véhicules doit être exécutée hors transaction.');
    }

    $foreignKeysEnabled = (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn() === 1;
    $pdo->exec('PRAGMA foreign_keys = OFF');
    try {
        $pdo->beginTransaction();

        if ($migrateProducts) {
            $pdo->exec('DROP TABLE IF EXISTS category_vehicle_new');
            $pdo->exec('DROP TABLE IF EXISTS product_vehicle_new');
            $pdo->exec(
                'CREATE TABLE category_vehicle_new (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    name TEXT NOT NULL UNIQUE
                        CHECK (name IN (\'Citadine\', \'Berline\', \'SUV\', \'4x4\', \'Minibus\', \'Utilitaire\')),
                    description TEXT,
                    created_at TEXT NOT NULL DEFAULT (strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\'))
                )'
            );
            $pdo->exec(
                'INSERT INTO category_vehicle_new (id, name) VALUES
                    (1, \'Citadine\'),
                    (2, \'Berline\'),
                    (3, \'SUV\'),
                    (4, \'4x4\'),
                    (5, \'Minibus\'),
                    (6, \'Utilitaire\')'
            );
            $pdo->exec(
                'CREATE TABLE product_vehicle_new (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    category_id INTEGER NOT NULL,
                    brand TEXT NOT NULL,
                    model TEXT NOT NULL,
                    year INTEGER
                        CHECK (year IS NULL OR (typeof(year) = \'integer\' AND year >= 1886)),
                    seats INTEGER
                        CHECK (seats IS NULL OR (typeof(seats) = \'integer\' AND seats > 0)),
                    transmission TEXT
                        CHECK (transmission IS NULL OR transmission IN (\'manuelle\', \'automatique\')),
                    fuel TEXT
                        CHECK (fuel IS NULL OR fuel IN (\'essence\', \'diesel\', \'hybride\', \'électrique\')),
                    doors INTEGER
                        CHECK (doors IS NULL OR (typeof(doors) = \'integer\' AND doors > 0)),
                    luggage INTEGER
                        CHECK (luggage IS NULL OR (typeof(luggage) = \'integer\' AND luggage >= 0)),
                    air_conditioning INTEGER
                        CHECK (air_conditioning IS NULL OR
                            (typeof(air_conditioning) = \'integer\' AND air_conditioning IN (0, 1))),
                    price_per_day INTEGER NOT NULL
                        CHECK (typeof(price_per_day) = \'integer\' AND price_per_day >= 0),
                    deposit_amount INTEGER NOT NULL DEFAULT 0
                        CHECK (typeof(deposit_amount) = \'integer\' AND deposit_amount >= 0),
                    image_path TEXT,
                    status TEXT NOT NULL DEFAULT \'disponible\'
                        CHECK (status IN (\'disponible\', \'maintenance\', \'hors_service\')),
                    plate_number TEXT NOT NULL UNIQUE,
                    description TEXT,
                    created_at TEXT NOT NULL DEFAULT (strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\')),
                    supprime_le TEXT,
                    FOREIGN KEY (category_id) REFERENCES category_vehicle_new (id) ON DELETE RESTRICT
                )'
            );
            $pdo->exec(
                'INSERT INTO product_vehicle_new
                    (id, category_id, brand, model, year, seats, transmission, fuel, doors, luggage,
                     air_conditioning, price_per_day, deposit_amount, image_path, status,
                     plate_number, description, created_at, supprime_le)
                 SELECT p.id,
                        COALESCE((
                            SELECT c_new.id
                            FROM category_vehicle_new c_new
                            JOIN category c_old ON c_old.name = c_new.name
                            WHERE c_old.id = p.category_id
                            LIMIT 1
                        ), 1),
                        \'À compléter\',
                        p.name,
                        NULL, NULL, NULL, NULL, NULL, NULL, NULL,
                        p.price_cents,
                        0,
                        NULL,
                        CASE WHEN p.is_active = 1 THEN \'disponible\' ELSE \'hors_service\' END,
                        p.sku,
                        p.description,
                        p.created_at,
                        p.supprime_le
                 FROM product p'
            );
        }

        if ($migrateOrders) {
            $pdo->exec('DROP VIEW IF EXISTS order_totals');
            $pdo->exec('DROP TABLE IF EXISTS order_vehicle_new');
            $pdo->exec(
                'CREATE TABLE order_vehicle_new (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    reference TEXT NOT NULL UNIQUE,
                    customer_id INTEGER NOT NULL,
                    status TEXT NOT NULL DEFAULT \'en_attente\'
                        CHECK (status IN (\'en_attente\', \'confirmee\', \'en_cours\', \'terminee\', \'annulee\')),
                    pickup_date TEXT NOT NULL,
                    return_date TEXT NOT NULL,
                    pickup_location TEXT NOT NULL,
                    return_location TEXT NOT NULL,
                    ordered_at TEXT NOT NULL DEFAULT (strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\')),
                    total_cents INTEGER NOT NULL DEFAULT 0
                        CHECK (typeof(total_cents) = \'integer\' AND total_cents >= 0),
                    supprime_le TEXT,
                    created_at TEXT NOT NULL DEFAULT (strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\')),
                    updated_at TEXT NOT NULL DEFAULT (strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\')),
                    CHECK (
                        date(pickup_date) IS NOT NULL
                        AND date(return_date) IS NOT NULL
                        AND date(return_date) > date(pickup_date)
                    ),
                    CHECK (length(trim(pickup_location)) > 0),
                    CHECK (length(trim(return_location)) > 0),
                    FOREIGN KEY (customer_id) REFERENCES customer (id) ON DELETE RESTRICT
                )'
            );
            $pdo->exec(
                'INSERT INTO order_vehicle_new
                    (id, reference, customer_id, status, pickup_date, return_date,
                     pickup_location, return_location, ordered_at, total_cents,
                     supprime_le, created_at, updated_at)
                 SELECT id,
                        reference,
                        customer_id,
                        CASE status
                            WHEN \'confirmed\' THEN \'confirmee\'
                            WHEN \'confirmee\' THEN \'confirmee\'
                            WHEN \'processing\' THEN \'en_cours\'
                            WHEN \'en_cours\' THEN \'en_cours\'
                            WHEN \'shipped\' THEN \'terminee\'
                            WHEN \'delivered\' THEN \'terminee\'
                            WHEN \'terminee\' THEN \'terminee\'
                            WHEN \'cancelled\' THEN \'annulee\'
                            WHEN \'annulee\' THEN \'annulee\'
                            ELSE \'en_attente\'
                        END,
                        COALESCE(date(substr(ordered_at, 1, 10)), date(\'now\')),
                        date(COALESCE(date(substr(ordered_at, 1, 10)), date(\'now\')), \'+1 day\'),
                        \'À définir\',
                        \'À définir\',
                        ordered_at,
                        total_cents,
                        supprime_le,
                        created_at,
                        updated_at
                 FROM "order"'
            );
        }

        if ($migrateProducts) {
            $pdo->exec('DROP TABLE product');
            $pdo->exec('DROP TABLE category');
            $pdo->exec('ALTER TABLE category_vehicle_new RENAME TO category');
            $pdo->exec('ALTER TABLE product_vehicle_new RENAME TO product');
        }
        if ($migrateOrders) {
            $pdo->exec('DROP TRIGGER IF EXISTS order_line_total_insert');
            $pdo->exec('DROP TRIGGER IF EXISTS order_line_total_update');
            $pdo->exec('DROP TRIGGER IF EXISTS order_line_total_delete');
            $pdo->exec('DROP TABLE "order"');
            $pdo->exec('ALTER TABLE order_vehicle_new RENAME TO "order"');
        }

        $violations = $pdo->query('PRAGMA foreign_key_check')->fetchAll();
        if ($violations !== []) {
            throw new RuntimeException('La migration a créé des références étrangères invalides.');
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    } finally {
        $pdo->exec('PRAGMA foreign_keys = ' . ($foreignKeysEnabled ? 'ON' : 'OFF'));
    }
};
