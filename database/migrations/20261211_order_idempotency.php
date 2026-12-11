<?php

declare(strict_types=1);

return static function (PDO $pdo): void {
    $columns = array_column($pdo->query('PRAGMA table_info("order")')->fetchAll(), 'name');
    if (!in_array('idempotency_key', $columns, true)) {
        $pdo->exec('ALTER TABLE "order" ADD COLUMN idempotency_key TEXT');
    }
    $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_order_idempotency_key ON "order"(idempotency_key) WHERE idempotency_key IS NOT NULL');
};
