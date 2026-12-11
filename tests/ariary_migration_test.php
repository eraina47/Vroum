<?php

declare(strict_types=1);

use Vroum\Support\Money;

require dirname(__DIR__) . '/vendor/autoload.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec(
    'CREATE TABLE "order" (id INTEGER PRIMARY KEY, total_cents INTEGER NOT NULL);
     CREATE TABLE order_line (order_id INTEGER, unit_price_cents INTEGER NOT NULL);
     CREATE TABLE rental_option (price_cents INTEGER NOT NULL);
     CREATE TRIGGER t AFTER INSERT ON order_line BEGIN
         UPDATE "order" SET total_cents = NEW.unit_price_cents WHERE id = NEW.order_id;
     END;
     INSERT INTO "order" VALUES (1, 0);
     INSERT INTO order_line VALUES (1, 120000);'
);
$migration = require dirname(__DIR__) . '/database/migrations/20261210_ariary_columns.php';
$migration($pdo);
$migration($pdo); // doit pouvoir être relancée

if (
    (int) $pdo->query('SELECT total_ariary FROM "order"')->fetchColumn() !== 120000
    || (int) $pdo->query('SELECT unit_price_ariary FROM order_line')->fetchColumn() !== 120000
    || $pdo->query('SELECT COUNT(price_ariary) FROM rental_option')->fetchColumn() === false
    || Money::format(120000) !== '120 000 Ar'
) {
    throw new RuntimeException('La migration Ariary a échoué.');
}

echo "Migration des colonnes en Ariary validée.\n";
