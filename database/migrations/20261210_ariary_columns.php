<?php

declare(strict_types=1);

// Renomme les anciennes colonnes « *_cents » en « *_ariary » sans toucher aux données.
return static function (PDO $pdo): void {
    $renames = [
        ['order', 'total_cents', 'total_ariary'],
        ['order_line', 'unit_price_cents', 'unit_price_ariary'],
        ['rental_option', 'price_cents', 'price_ariary'],
    ];
    $pending = [];
    foreach ($renames as [$table, $old, $new]) {
        $columns = array_column($pdo->query('PRAGMA table_info("' . $table . '")')->fetchAll(PDO::FETCH_ASSOC), 'name');
        if (in_array($old, $columns, true) && !in_array($new, $columns, true)) {
            $pending[] = [$table, $old, $new];
        }
    }
    if ($pending === []) {
        return;
    }

    $pdo->beginTransaction();
    try {
        // La vue et les triggers qui citent les anciens noms sont recréés ensuite par schema.sql.
        $objects = $pdo->query(
            "SELECT type, name FROM sqlite_master WHERE type IN ('trigger', 'view') AND sql LIKE '%\_cents%' ESCAPE '\'"
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($objects as $object) {
            $pdo->exec('DROP ' . strtoupper($object['type']) . ' IF EXISTS "' . $object['name'] . '"');
        }
        foreach ($pending as [$table, $old, $new]) {
            $pdo->exec('ALTER TABLE "' . $table . '" RENAME COLUMN ' . $old . ' TO ' . $new);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
};
