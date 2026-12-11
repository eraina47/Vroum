<?php

declare(strict_types=1);

namespace Vroum\Services;

use PDO;

final class LoginRateLimiter
{
    private const ACCOUNT_IP_MAX_FAILURES = 5;
    private const IP_MAX_FAILURES = 30;
    private const WINDOW_SECONDS = 900;
    private const BLOCK_SECONDS = 900;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function keys(string $email, string $ipAddress): array
    {
        return [
            hash('sha256', "ip\0" . $ipAddress) => self::IP_MAX_FAILURES,
            hash('sha256', "account-ip\0" . $email . "\0" . $ipAddress) => self::ACCOUNT_IP_MAX_FAILURES,
        ];
    }

    public function isBlocked(array $keys): bool
    {
        $now = time();
        $cleanup = $this->pdo->prepare(
            'DELETE FROM auth_login_attempt
             WHERE window_started_at < :cutoff
               AND (blocked_until IS NULL OR blocked_until <= :now)'
        );
        $cleanup->execute([
            ':cutoff' => $now - (self::WINDOW_SECONDS * 2),
            ':now' => $now,
        ]);

        $statement = $this->pdo->prepare(
            'SELECT blocked_until
             FROM auth_login_attempt
             WHERE bucket_key = :bucket_key
             LIMIT 1'
        );
        foreach (array_keys($keys) as $key) {
            $statement->execute([':bucket_key' => $key]);
            $blockedUntil = $statement->fetchColumn();
            if ($blockedUntil !== false && $blockedUntil !== null && (int) $blockedUntil > $now) {
                return true;
            }
        }

        return false;
    }

    public function recordFailure(array $keys): void
    {
        $find = $this->pdo->prepare(
            'SELECT failed_attempts, window_started_at, blocked_until
             FROM auth_login_attempt
             WHERE bucket_key = :bucket_key
             LIMIT 1'
        );
        $insert = $this->pdo->prepare(
            'INSERT INTO auth_login_attempt
                (bucket_key, failed_attempts, window_started_at, blocked_until)
             VALUES (:bucket_key, :failed_attempts, :window_started_at, :blocked_until)'
        );
        $update = $this->pdo->prepare(
            'UPDATE auth_login_attempt
             SET failed_attempts = :failed_attempts,
                 window_started_at = :window_started_at,
                 blocked_until = :blocked_until
             WHERE bucket_key = :bucket_key'
        );

        $now = time();
        $this->pdo->beginTransaction();
        foreach ($keys as $key => $maximumFailures) {
            $find->execute([':bucket_key' => $key]);
            $attempt = $find->fetch();
            if ($attempt === false) {
                $failedAttempts = 1;
                $windowStartedAt = $now;
            } elseif (
                $now - (int) $attempt['window_started_at'] >= self::WINDOW_SECONDS
                || ($attempt['blocked_until'] !== null && (int) $attempt['blocked_until'] <= $now)
            ) {
                $failedAttempts = 1;
                $windowStartedAt = $now;
            } else {
                $failedAttempts = (int) $attempt['failed_attempts'] + 1;
                $windowStartedAt = (int) $attempt['window_started_at'];
            }

            $blockedUntil = $failedAttempts >= $maximumFailures
                ? $now + self::BLOCK_SECONDS
                : null;
            $parameters = [
                ':bucket_key' => $key,
                ':failed_attempts' => $failedAttempts,
                ':window_started_at' => $windowStartedAt,
                ':blocked_until' => $blockedUntil,
            ];

            if ($attempt === false) {
                $insert->execute($parameters);
            } else {
                $update->execute($parameters);
            }
        }
        $this->pdo->commit();
    }

    public function clear(array $keys): void
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM auth_login_attempt WHERE bucket_key = :bucket_key'
        );
        foreach (array_keys($keys) as $key) {
            $statement->execute([':bucket_key' => $key]);
        }
    }
}
