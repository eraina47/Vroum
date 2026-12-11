<?php

declare(strict_types=1);

function load_project_environment(): void
{
    $envFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
    if (is_file($envFile)) {
        $envValues = parse_ini_file($envFile, false, INI_SCANNER_RAW);
        if ($envValues === false) {
            throw new RuntimeException('Impossible de lire le fichier .env.');
        }

        foreach ($envValues as $name => $value) {
            $value = (string) $value;
            if (strlen($value) >= 2 && (($value[0] === '"' && substr($value, -1) === '"') || ($value[0] === "'" && substr($value, -1) === "'"))) {
                $value = substr($value, 1, -1);
            }
            if (getenv((string) $name) === false) {
                putenv((string) $name . '=' . $value);
            }
        }
    }
}

function open_database_connection(): PDO
{
    load_project_environment();
    $databasePath = (string) (getenv('VROUM_DB_PATH') ?: __DIR__ . DIRECTORY_SEPARATOR . 'vroum.sqlite');
    $pdo = new PDO('sqlite:' . $databasePath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}

function migrate_database(PDO $pdo): void
{
    $liveDateIndexExists = $pdo->query(
        'SELECT 1 FROM sqlite_master WHERE type = \'index\' AND name = \'idx_order_live_date_id\''
    )->fetchColumn() !== false;
    $schemaPath = __DIR__ . DIRECTORY_SEPARATOR . 'schema.sql';
    $schema = file_get_contents($schemaPath);
    if ($schema === false) {
        throw new RuntimeException('Impossible de lire database/schema.sql.');
    }
    $hasTable = static function (string $table) use ($pdo): bool {
        $statement = $pdo->prepare('SELECT 1 FROM sqlite_master WHERE type = :type AND name = :name');
        $statement->execute([':type' => 'table', ':name' => trim($table, '"')]);
        return $statement->fetchColumn() !== false;
    };
    $preAddColumn = static function (string $table, string $column, string $sql) use ($pdo, $hasTable): void {
        if (!$hasTable($table)) {
            return;
        }
        $tableName = trim($table, '"');
        $quotedTable = '"' . str_replace('"', '""', $tableName) . '"';
        $columns = $pdo->query('PRAGMA table_info(' . $quotedTable . ')')->fetchAll();
        foreach ($columns as $existing) {
            if ($existing['name'] === $column || $existing['name'] === str_replace('_cents', '_ariary', $column)) {
                return;
            }
        }
        $pdo->exec($sql);
    };
    $preAddColumn('customer', 'user_id', 'ALTER TABLE customer ADD COLUMN user_id INTEGER REFERENCES "user"(id) ON DELETE SET NULL');
    $preAddColumn('customer', 'supprime_le', 'ALTER TABLE customer ADD COLUMN supprime_le TEXT');
    $preAddColumn('product', 'supprime_le', 'ALTER TABLE product ADD COLUMN supprime_le TEXT');
    $preAddColumn('"user"', 'locale', 'ALTER TABLE "user" ADD COLUMN locale TEXT NOT NULL DEFAULT \'fr\' CHECK (locale IN (\'fr\', \'en\'))');
    $preAddColumn('"user"', 'pending_email', 'ALTER TABLE "user" ADD COLUMN pending_email TEXT');
    $preAddColumn('"user"', 'email_change_token_hash', 'ALTER TABLE "user" ADD COLUMN email_change_token_hash TEXT');
    $preAddColumn('"user"', 'email_change_expires_at', 'ALTER TABLE "user" ADD COLUMN email_change_expires_at TEXT');
    $preAddColumn('"user"', 'password_reset_token_hash', 'ALTER TABLE "user" ADD COLUMN password_reset_token_hash TEXT');
    $preAddColumn('"user"', 'password_reset_expires_at', 'ALTER TABLE "user" ADD COLUMN password_reset_expires_at TEXT');
    $userColumnsBeforeVerification = $pdo->query('PRAGMA table_info("user")')->fetchAll();
    $hadVerificationColumn = in_array('email_verified_at', array_column($userColumnsBeforeVerification, 'name'), true);
    $preAddColumn('"user"', 'email_verified_at', 'ALTER TABLE "user" ADD COLUMN email_verified_at TEXT');
    $preAddColumn('"user"', 'email_verify_token_hash', 'ALTER TABLE "user" ADD COLUMN email_verify_token_hash TEXT');
    $preAddColumn('"user"', 'email_verify_expires_at', 'ALTER TABLE "user" ADD COLUMN email_verify_expires_at TEXT');
    if (!$hadVerificationColumn && $hasTable('"user"')) {
        $pdo->exec('UPDATE "user" SET email_verified_at = strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\')');
    }
    $preAddColumn('"order"', 'total_cents', 'ALTER TABLE "order" ADD COLUMN total_cents INTEGER NOT NULL DEFAULT 0');
    $preAddColumn('"order"', 'idempotency_key', 'ALTER TABLE "order" ADD COLUMN idempotency_key TEXT');
    $preAddColumn('"order"', 'supprime_le', 'ALTER TABLE "order" ADD COLUMN supprime_le TEXT');
    $preAddColumn(
        'rental_option',
        'price_cents',
        'ALTER TABLE rental_option ADD COLUMN price_cents INTEGER NOT NULL DEFAULT 0 CHECK (typeof(price_cents) = \'integer\' AND price_cents >= 0)'
    );
    $preAddColumn(
        'rental_option',
        'billing_mode',
        'ALTER TABLE rental_option ADD COLUMN billing_mode TEXT NOT NULL DEFAULT \'per_day\' CHECK (billing_mode IN (\'per_day\', \'fixed\'))'
    );
    $vehicleRentalMigration = require __DIR__ . DIRECTORY_SEPARATOR
        . 'migrations' . DIRECTORY_SEPARATOR . '20261208_vehicle_rentals.php';
    $vehicleRentalMigration($pdo);
    $ariaryMigration = require __DIR__ . DIRECTORY_SEPARATOR
        . 'migrations' . DIRECTORY_SEPARATOR . '20261210_ariary_columns.php';
    $ariaryMigration($pdo);
    $pdo->exec($schema);
    $preferencesMigration = require __DIR__ . DIRECTORY_SEPARATOR
        . 'migrations' . DIRECTORY_SEPARATOR . '20261211_user_preferences.php';
    $preferencesMigration($pdo);
    $idempotencyMigration = require __DIR__ . DIRECTORY_SEPARATOR
        . 'migrations' . DIRECTORY_SEPARATOR . '20261211_order_idempotency.php';
    $idempotencyMigration($pdo);
    if (!$liveDateIndexExists) {
        $pdo->exec('ANALYZE "order"');
    }
    $vehicleReleaseMigration = require __DIR__ . DIRECTORY_SEPARATOR
        . 'migrations' . DIRECTORY_SEPARATOR . '20261209_vehicle_release.php';
    $vehicleReleaseMigration($pdo);
    $reservationPricingMigration = require __DIR__ . DIRECTORY_SEPARATOR
        . 'migrations' . DIRECTORY_SEPARATOR . '20261208_reservation_pricing.php';
    $reservationPricingMigration($pdo);
    $statusHistoryMigration = require __DIR__ . DIRECTORY_SEPARATOR
        . 'migrations' . DIRECTORY_SEPARATOR . '20261211_order_status_history.php';
    $statusHistoryMigration($pdo);

    $addColumnIfMissing = static function (string $table, string $column, string $sql) use ($pdo): void {
        $tableName = trim($table, '"');
        $columns = $pdo->query('PRAGMA table_info("' . str_replace('"', '""', $tableName) . '")')->fetchAll();
        foreach ($columns as $existing) {
            if ($existing['name'] === $column) {
                return;
            }
        }
        $pdo->exec($sql);
    };
    $addColumnIfMissing('customer', 'user_id', 'ALTER TABLE customer ADD COLUMN user_id INTEGER REFERENCES "user"(id) ON DELETE SET NULL');
    $addColumnIfMissing('customer', 'supprime_le', 'ALTER TABLE customer ADD COLUMN supprime_le TEXT');
    $addColumnIfMissing('product', 'supprime_le', 'ALTER TABLE product ADD COLUMN supprime_le TEXT');
    $addColumnIfMissing('"order"', 'total_ariary', 'ALTER TABLE "order" ADD COLUMN total_ariary INTEGER NOT NULL DEFAULT 0');
    $addColumnIfMissing('"order"', 'supprime_le', 'ALTER TABLE "order" ADD COLUMN supprime_le TEXT');
    $pdo->exec('CREATE TABLE IF NOT EXISTS audit_log (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        actor_id INTEGER REFERENCES "user"(id) ON DELETE SET NULL,
        entity_type TEXT NOT NULL,
        entity_id INTEGER NOT NULL,
        action TEXT NOT NULL,
        details TEXT,
        created_at TEXT NOT NULL DEFAULT (strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\'))
    )');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_customer_user ON customer(user_id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_customer_deleted ON customer(supprime_le)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_customer_live_by_user ON customer(user_id,id) WHERE supprime_le IS NULL');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_product_deleted ON product(supprime_le)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_order_deleted ON "order"(supprime_le)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_order_active_date ON "order"(ordered_at DESC,customer_id) WHERE supprime_le IS NULL');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_order_live_date_id ON "order"(ordered_at DESC,id DESC) WHERE supprime_le IS NULL');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_audit_log_created ON audit_log(created_at DESC)');
    $pdo->exec('CREATE TRIGGER IF NOT EXISTS order_line_total_insert AFTER INSERT ON order_line BEGIN
        UPDATE "order" SET total_ariary=(SELECT COALESCE(SUM(quantity*unit_price_ariary),0) FROM order_line WHERE order_id=NEW.order_id) WHERE id=NEW.order_id;
    END');
    $pdo->exec('CREATE TRIGGER IF NOT EXISTS order_line_total_update AFTER UPDATE ON order_line BEGIN
        UPDATE "order" SET total_ariary=(SELECT COALESCE(SUM(quantity*unit_price_ariary),0) FROM order_line WHERE order_id=NEW.order_id) WHERE id=NEW.order_id;
        UPDATE "order" SET total_ariary=(SELECT COALESCE(SUM(quantity*unit_price_ariary),0) FROM order_line WHERE order_id=OLD.order_id) WHERE id=OLD.order_id AND OLD.order_id<>NEW.order_id;
    END');
    $pdo->exec('CREATE TRIGGER IF NOT EXISTS order_line_total_delete AFTER DELETE ON order_line BEGIN
        UPDATE "order" SET total_ariary=(SELECT COALESCE(SUM(quantity*unit_price_ariary),0) FROM order_line WHERE order_id=OLD.order_id) WHERE id=OLD.order_id;
    END');

    $userSchemaQuery = $pdo->prepare(
        'SELECT sql FROM sqlite_master WHERE type = :type AND name = :name LIMIT 1'
    );
    $userSchemaQuery->execute([':type' => 'table', ':name' => 'user']);
    $userSchema = $userSchemaQuery->fetchColumn();
    $userSchemaQuery->closeCursor();
    if (is_string($userSchema) && stripos($userSchema, "'visiteur'") === false) {
        $columns = $pdo->query('PRAGMA table_info("user")')->fetchAll();
        $columnNames = array_column($columns, 'name');
        $mustChange = in_array('must_change_password', $columnNames, true) ? 'must_change_password' : '0';
        $sessionVersion = in_array('session_version', $columnNames, true) ? 'session_version' : '0';
        $locale = in_array('locale', $columnNames, true) ? 'locale' : "'fr'";
        $pendingEmail = in_array('pending_email', $columnNames, true) ? 'pending_email' : 'NULL';
        $emailTokenHash = in_array('email_change_token_hash', $columnNames, true)
            ? 'email_change_token_hash'
            : 'NULL';
        $emailTokenExpiry = in_array('email_change_expires_at', $columnNames, true)
            ? 'email_change_expires_at'
            : 'NULL';
        $passwordResetTokenHash = in_array('password_reset_token_hash', $columnNames, true)
            ? 'password_reset_token_hash'
            : 'NULL';
        $passwordResetExpiry = in_array('password_reset_expires_at', $columnNames, true)
            ? 'password_reset_expires_at'
            : 'NULL';
        $verifiedAt = in_array('email_verified_at', $columnNames, true) ? 'email_verified_at' : 'NULL';
        $verifyToken = in_array('email_verify_token_hash', $columnNames, true) ? 'email_verify_token_hash' : 'NULL';
        $verifyExpiry = in_array('email_verify_expires_at', $columnNames, true) ? 'email_verify_expires_at' : 'NULL';
        $createdAt = in_array('created_at', $columnNames, true)
            ? 'created_at'
            : "strftime('%Y-%m-%dT%H:%M:%fZ', 'now')";
        $pdo->exec('PRAGMA foreign_keys = OFF');
        try {
            $pdo->beginTransaction();
            $pdo->exec('CREATE TABLE "_user_new" (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                display_name TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT \'utilisateur\'
                    CHECK (role IN (\'visiteur\',\'utilisateur\',\'gestionnaire\',\'administrateur\')),
                is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0,1)),
                must_change_password INTEGER NOT NULL DEFAULT 0 CHECK (must_change_password IN (0,1)),
                session_version INTEGER NOT NULL DEFAULT 0 CHECK (session_version >= 0),
                locale TEXT NOT NULL DEFAULT \'fr\' CHECK (locale IN (\'fr\',\'en\')),
                pending_email TEXT,
                email_change_token_hash TEXT UNIQUE,
                email_change_expires_at TEXT,
                password_reset_token_hash TEXT UNIQUE,
                password_reset_expires_at TEXT,
                email_verified_at TEXT,
                email_verify_token_hash TEXT UNIQUE,
                email_verify_expires_at TEXT,
                created_at TEXT NOT NULL DEFAULT (strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\'))
            )');
            $pdo->exec(
                'INSERT INTO "_user_new" (id,display_name,email,password_hash,role,is_active,must_change_password,session_version,locale,pending_email,email_change_token_hash,email_change_expires_at,password_reset_token_hash,password_reset_expires_at,email_verified_at,email_verify_token_hash,email_verify_expires_at,created_at)
                 SELECT id,display_name,email,password_hash,role,is_active,' . $mustChange . ',' . $sessionVersion . ',' . $locale . ',' . $pendingEmail . ',' . $emailTokenHash . ',' . $emailTokenExpiry . ',' . $passwordResetTokenHash . ',' . $passwordResetExpiry . ',' . $verifiedAt . ',' . $verifyToken . ',' . $verifyExpiry . ',' . $createdAt . ' FROM "user"'
            );
            $pdo->exec('DROP TABLE "user"');
            $pdo->exec('ALTER TABLE "_user_new" RENAME TO "user"');
            $pdo->commit();
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        } finally {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }
    }

    $userColumnQuery = $pdo->prepare('PRAGMA table_info("user")');
    $userColumnQuery->execute();
    $userColumns = $userColumnQuery->fetchAll();
    $columnMigrations = [
        'must_change_password' => 'ALTER TABLE "user" ADD COLUMN must_change_password INTEGER NOT NULL DEFAULT 0 CHECK (typeof(must_change_password) = \'integer\' AND must_change_password IN (0, 1))',
        'session_version' => 'ALTER TABLE "user" ADD COLUMN session_version INTEGER NOT NULL DEFAULT 0 CHECK (typeof(session_version) = \'integer\' AND session_version >= 0)',
        'locale' => 'ALTER TABLE "user" ADD COLUMN locale TEXT NOT NULL DEFAULT \'fr\' CHECK (locale IN (\'fr\', \'en\'))',
        'pending_email' => 'ALTER TABLE "user" ADD COLUMN pending_email TEXT',
        'email_change_token_hash' => 'ALTER TABLE "user" ADD COLUMN email_change_token_hash TEXT',
        'email_change_expires_at' => 'ALTER TABLE "user" ADD COLUMN email_change_expires_at TEXT',
        'password_reset_token_hash' => 'ALTER TABLE "user" ADD COLUMN password_reset_token_hash TEXT',
        'password_reset_expires_at' => 'ALTER TABLE "user" ADD COLUMN password_reset_expires_at TEXT',
        'email_verified_at' => 'ALTER TABLE "user" ADD COLUMN email_verified_at TEXT',
        'email_verify_token_hash' => 'ALTER TABLE "user" ADD COLUMN email_verify_token_hash TEXT',
        'email_verify_expires_at' => 'ALTER TABLE "user" ADD COLUMN email_verify_expires_at TEXT',
    ];
    $existingUserColumns = [];
    foreach ($userColumns as $column) {
        $existingUserColumns[] = $column['name'];
    }
    foreach ($columnMigrations as $columnName => $statement) {
        if (!in_array($columnName, $existingUserColumns, true)) {
            $pdo->exec($statement);
        }
    }
    $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_user_pending_email_unique
        ON "user"(pending_email) WHERE pending_email IS NOT NULL');
    $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_user_email_change_token_unique
        ON "user"(email_change_token_hash) WHERE email_change_token_hash IS NOT NULL');
    $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_user_password_reset_token_unique
        ON "user"(password_reset_token_hash) WHERE password_reset_token_hash IS NOT NULL');
    $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_user_email_verify_token_unique
        ON "user"(email_verify_token_hash) WHERE email_verify_token_hash IS NOT NULL');
}

function connect_database(): PDO
{
    $pdo = open_database_connection();
    migrate_database($pdo);
    return $pdo;
}
