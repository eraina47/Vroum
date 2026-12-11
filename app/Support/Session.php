<?php

declare(strict_types=1);

namespace Vroum\Support;

use RuntimeException;

final class Session
{
    private const IDLE_TIMEOUT_SECONDS = 1800;
    private const ABSOLUTE_TIMEOUT_SECONDS = 28800;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('VROUMSESSID');
        $secureCookie = getenv('SESSION_SECURE_COOKIE') === '1'
            || (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $secureCookie,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        if (!session_start()) {
            throw new RuntimeException('Impossible de démarrer la session.');
        }

        $now = time();
        $idleExpired = isset($_SESSION['last_activity'])
            && $now - (int) $_SESSION['last_activity'] > self::IDLE_TIMEOUT_SECONDS;
        $absoluteExpired = isset($_SESSION['authenticated_at'])
            && $now - (int) $_SESSION['authenticated_at'] > self::ABSOLUTE_TIMEOUT_SECONDS;

        if ($idleExpired || $absoluteExpired) {
            self::destroyCurrentSession();
            if (!session_start()) {
                throw new RuntimeException('Impossible de renouveler la session expirée.');
            }
        }

        if (isset($_SESSION['user_id'])) {
            $_SESSION['last_activity'] = $now;
        }
    }

    public static function authenticate(int $userId, int $sessionVersion): void
    {
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Impossible de renouveler l’identifiant de session.');
        }

        $_SESSION = [
            'user_id' => $userId,
            'session_version' => $sessionVersion,
            'authenticated_at' => time(),
            'last_activity' => time(),
            'csrf_token' => bin2hex(random_bytes(32)),
        ];
    }

    public static function logout(): void
    {
        self::destroyCurrentSession();
    }

    private static function destroyCurrentSession(): void
    {
        $_SESSION = [];
        $cookie = session_get_cookie_params();
        if (ini_get('session.use_cookies')) {
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $cookie['path'],
                'domain' => $cookie['domain'],
                'secure' => $cookie['secure'],
                'httponly' => $cookie['httponly'],
                'samesite' => $cookie['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
        session_id('');
    }
}
