<?php

declare(strict_types=1);

return static function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_preference (
        user_id INTEGER PRIMARY KEY REFERENCES \"user\"(id) ON DELETE CASCADE,
        locale TEXT NOT NULL DEFAULT 'fr' CHECK (locale IN ('fr', 'en')),
        notifications_enabled INTEGER NOT NULL DEFAULT 1
            CHECK (typeof(notifications_enabled) = 'integer' AND notifications_enabled IN (0, 1))
    )");
    $pdo->exec("INSERT OR IGNORE INTO user_preference (user_id, locale, notifications_enabled)
        SELECT id, CASE WHEN locale IN ('fr', 'en') THEN locale ELSE 'fr' END, 1 FROM \"user\"");
};
