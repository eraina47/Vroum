<?php

declare(strict_types=1);

return static function (PDO $pdo): void {
    $columns = array_column(
        $pdo->query('PRAGMA table_info("rental_option")')->fetchAll(),
        'name'
    );
    if ($columns === []) {
        throw new RuntimeException('La table rental_option doit exister avant sa migration.');
    }

    if (!in_array('price_ariary', $columns, true)) {
        $pdo->exec(
            'ALTER TABLE rental_option
             ADD COLUMN price_ariary INTEGER NOT NULL DEFAULT 0
                 CHECK (typeof(price_ariary) = \'integer\' AND price_ariary >= 0)'
        );
    }
    if (!in_array('billing_mode', $columns, true)) {
        $pdo->exec(
            'ALTER TABLE rental_option
             ADD COLUMN billing_mode TEXT NOT NULL DEFAULT \'per_day\'
                 CHECK (billing_mode IN (\'per_day\', \'fixed\'))'
        );
    }

    $pdo->exec(
        'INSERT OR IGNORE INTO rental_option (name, price_ariary, billing_mode) VALUES
            (\'GPS\', 20000, \'per_day\'),
            (\'Conducteur supplémentaire\', 40000, \'fixed\'),
            (\'Chauffeur\', 100000, \'per_day\')'
    );
    $pdo->exec(
        'UPDATE rental_option
         SET price_ariary = CASE name
                 WHEN \'GPS\' THEN 20000
                 WHEN \'Conducteur supplémentaire\' THEN 40000
                 WHEN \'Chauffeur\' THEN 100000
                 ELSE 0
             END,
             billing_mode = CASE name
                 WHEN \'Conducteur supplémentaire\' THEN \'fixed\'
                 ELSE \'per_day\'
             END'
    );
    $pdo->exec(
        'DELETE FROM rental_option
         WHERE name = \'Siège bébé\'
           AND NOT EXISTS (
               SELECT 1
               FROM order_line_rental_option AS selected
               WHERE selected.rental_option_id = rental_option.id
           )'
    );

    $pdo->exec('DROP VIEW IF EXISTS order_totals');
    $pdo->exec(
        'CREATE VIEW order_totals AS
         SELECT o.id AS order_id,
                COALESCE(SUM(
                    COALESCE(
                        ol.quantity * ol.unit_price_ariary
                            * CAST(julianday(o.return_date) - julianday(o.pickup_date) AS INTEGER),
                        0
                    )
                    + COALESCE(
                        ol.quantity * (
                            SELECT COALESCE(SUM(
                                CASE rental.billing_mode
                                    WHEN \'per_day\' THEN rental.price_ariary
                                        * CAST(julianday(o.return_date) - julianday(o.pickup_date) AS INTEGER)
                                    ELSE rental.price_ariary
                                END
                            ), 0)
                            FROM order_line_rental_option AS selected
                            JOIN rental_option AS rental ON rental.id = selected.rental_option_id
                            WHERE selected.order_line_id = ol.id
                        ),
                        0
                    )
                ), 0) AS total_ariary
         FROM "order" AS o
         LEFT JOIN order_line AS ol ON ol.order_id = o.id
         GROUP BY o.id'
    );

    foreach ([
        'order_line_total_insert',
        'order_line_total_update',
        'order_line_total_delete',
        'order_line_option_total_insert',
        'order_line_option_total_update',
        'order_line_option_total_delete',
        'order_dates_total_update',
        'rental_option_total_update',
    ] as $trigger) {
        $pdo->exec('DROP TRIGGER IF EXISTS "' . $trigger . '"');
    }

    $pdo->exec(
        'CREATE TRIGGER order_line_total_insert
         AFTER INSERT ON order_line
         BEGIN
             UPDATE "order"
             SET total_ariary = (SELECT total_ariary FROM order_totals WHERE order_id = NEW.order_id)
             WHERE id = NEW.order_id;
         END'
    );
    $pdo->exec(
        'CREATE TRIGGER order_line_total_update
         AFTER UPDATE ON order_line
         BEGIN
             UPDATE "order"
             SET total_ariary = (SELECT total_ariary FROM order_totals WHERE order_id = NEW.order_id)
             WHERE id = NEW.order_id;
             UPDATE "order"
             SET total_ariary = (SELECT total_ariary FROM order_totals WHERE order_id = OLD.order_id)
             WHERE id = OLD.order_id AND OLD.order_id <> NEW.order_id;
         END'
    );
    $pdo->exec(
        'CREATE TRIGGER order_line_total_delete
         AFTER DELETE ON order_line
         BEGIN
             UPDATE "order"
             SET total_ariary = (SELECT total_ariary FROM order_totals WHERE order_id = OLD.order_id)
             WHERE id = OLD.order_id;
         END'
    );
    $pdo->exec(
        'CREATE TRIGGER order_line_option_total_insert
         AFTER INSERT ON order_line_rental_option
         BEGIN
             UPDATE "order"
             SET total_ariary = (
                 SELECT total_ariary
                 FROM order_totals
                 WHERE order_id = (
                     SELECT order_id FROM order_line WHERE id = NEW.order_line_id
                 )
             )
             WHERE id = (
                 SELECT order_id FROM order_line WHERE id = NEW.order_line_id
             );
         END'
    );
    $pdo->exec(
        'CREATE TRIGGER order_line_option_total_update
         AFTER UPDATE ON order_line_rental_option
         BEGIN
             UPDATE "order"
             SET total_ariary = (
                 SELECT total_ariary
                 FROM order_totals
                 WHERE order_id = (
                     SELECT order_id FROM order_line WHERE id = OLD.order_line_id
                 )
             )
             WHERE id = (
                 SELECT order_id FROM order_line WHERE id = OLD.order_line_id
             );
             UPDATE "order"
             SET total_ariary = (
                 SELECT total_ariary
                 FROM order_totals
                 WHERE order_id = (
                     SELECT order_id FROM order_line WHERE id = NEW.order_line_id
                 )
             )
             WHERE id = (
                 SELECT order_id FROM order_line WHERE id = NEW.order_line_id
             );
         END'
    );
    $pdo->exec(
        'CREATE TRIGGER order_line_option_total_delete
         AFTER DELETE ON order_line_rental_option
         BEGIN
             UPDATE "order"
             SET total_ariary = (
                 SELECT total_ariary
                 FROM order_totals
                 WHERE order_id = (
                     SELECT order_id FROM order_line WHERE id = OLD.order_line_id
                 )
             )
             WHERE id = (
                 SELECT order_id FROM order_line WHERE id = OLD.order_line_id
             );
         END'
    );
    $pdo->exec(
        'CREATE TRIGGER order_dates_total_update
         AFTER UPDATE OF pickup_date, return_date ON "order"
         BEGIN
             UPDATE "order"
             SET total_ariary = (
                 SELECT total_ariary FROM order_totals WHERE order_id = NEW.id
             )
             WHERE id = NEW.id;
         END'
    );
    $pdo->exec(
        'CREATE TRIGGER rental_option_total_update
         AFTER UPDATE OF price_ariary, billing_mode ON rental_option
         BEGIN
             UPDATE "order"
             SET total_ariary = (
                 SELECT total_ariary FROM order_totals WHERE order_id = "order".id
             )
             WHERE id IN (
                 SELECT line.order_id
                 FROM order_line_rental_option AS selected
                 JOIN order_line AS line ON line.id = selected.order_line_id
                 WHERE selected.rental_option_id = NEW.id
             );
         END'
    );
    $pdo->exec(
        'UPDATE "order"
         SET total_ariary = (
             SELECT total_ariary FROM order_totals WHERE order_id = "order".id
         )'
    );
};
