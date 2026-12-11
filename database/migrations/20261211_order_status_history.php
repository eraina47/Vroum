<?php

declare(strict_types=1);

// Historique des changements de statut des réservations (relançable sans risque).
return static function (PDO $pdo): void {
    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS order_status_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL REFERENCES "order" (id) ON DELETE CASCADE,
    old_status TEXT NOT NULL
        CHECK (old_status IN ('en_attente', 'confirmee', 'en_cours', 'terminee', 'annulee')),
    new_status TEXT NOT NULL
        CHECK (new_status IN ('en_attente', 'confirmee', 'en_cours', 'terminee', 'annulee')),
    changed_by_user_id INTEGER REFERENCES "user" (id) ON DELETE SET NULL,
    changed_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
);
SQL);
    $pdo->exec(<<<'SQL'
CREATE INDEX IF NOT EXISTS idx_order_status_history_order
    ON order_status_history (order_id, changed_at, id);
SQL);
};
