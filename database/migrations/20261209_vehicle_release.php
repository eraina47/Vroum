<?php

declare(strict_types=1);

return static function (PDO $pdo): void {
    $addColumnIfMissing = static function (string $table, string $column, string $sql) use ($pdo): void {
        $tableName = trim($table, '"');
        $columns = array_column(
            $pdo->query('PRAGMA table_info("' . str_replace('"', '""', $tableName) . '")')->fetchAll(),
            'name'
        );
        if (!in_array($column, $columns, true)) {
            $pdo->exec($sql);
        }
    };

    $addColumnIfMissing('"order"', 'customer_hidden_at', 'ALTER TABLE "order" ADD COLUMN customer_hidden_at TEXT');
    $addColumnIfMissing('order_line', 'released_at', 'ALTER TABLE order_line ADD COLUMN released_at TEXT');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_order_line_product_release ON order_line(product_id, released_at)');
};
