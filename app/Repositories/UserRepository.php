<?php

declare(strict_types=1);

namespace Vroum\Repositories;

use PDO;
use Vroum\Services\AuditLogService;

final class UserRepository
{
    private readonly AuditLogService $audit;

    public function __construct(private readonly PDO $pdo, ?AuditLogService $audit = null)
    {
        $this->audit = $audit ?? new AuditLogService($pdo);
    }

    public function auditLog(): AuditLogService
    {
        return $this->audit;
    }

    public function findByEmail(string $email): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT u.id, u.display_name, u.email, u.password_hash, u.role, u.is_active,
                    u.must_change_password, u.session_version,
                    COALESCE(p.locale, u.locale, \'fr\') AS locale,
                    COALESCE(p.notifications_enabled, 1) AS notifications_enabled,
                    u.email_verified_at
             FROM "user" AS u LEFT JOIN user_preference AS p ON p.user_id = u.id
             WHERE u.email = :email
             LIMIT 1'
        );
        $statement->execute([':email' => $email]);
        $user = $statement->fetch();

        return $user === false ? null : $user;
    }

    public function findById(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT u.id, u.display_name, u.email, u.role, u.is_active,
                    u.must_change_password, u.session_version,
                    COALESCE(p.locale, u.locale, \'fr\') AS locale,
                    COALESCE(p.notifications_enabled, 1) AS notifications_enabled,
                    u.pending_email, u.created_at, u.email_verified_at
             FROM "user" AS u LEFT JOIN user_preference AS p ON p.user_id = u.id
             WHERE u.id = :id
             LIMIT 1'
        );
        $statement->execute([':id' => $id]);
        $user = $statement->fetch();

        return $user === false ? null : $user;
    }

    public function findByEmailForPasswordChange(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, password_hash, session_version, must_change_password
             FROM "user"
             WHERE id = :id
             LIMIT 1'
        );
        $statement->execute([':id' => $id]);
        $user = $statement->fetch();

        return $user === false ? null : $user;
    }

    public function create(string $displayName, string $email, string $passwordHash, ?string $verificationTokenHash = null, ?string $verificationExpiresAt = null): bool
    {
        $transactionStarted = false;
        try {
            $this->pdo->exec('BEGIN IMMEDIATE');
            $transactionStarted = true;

            $statement = $this->pdo->prepare(
                'INSERT INTO "user" (display_name, email, password_hash, email_verified_at, email_verify_token_hash, email_verify_expires_at)
                 VALUES (:display_name, :email, :password_hash, :verified_at, :token_hash, :expires_at)
                 ON CONFLICT (email) DO NOTHING'
            );
            $statement->execute([
                ':display_name' => $displayName,
                ':email' => $email,
                ':password_hash' => $passwordHash,
                ':verified_at' => $verificationTokenHash === null ? gmdate('Y-m-d H:i:s') : null,
                ':token_hash' => $verificationTokenHash,
                ':expires_at' => $verificationExpiresAt,
            ]);
            if ($statement->rowCount() !== 1) {
                $this->pdo->exec('ROLLBACK');
                $transactionStarted = false;
                return false;
            }

            $userId = (int) $this->pdo->lastInsertId();
            $customer = $this->pdo->prepare(
                'INSERT INTO customer (name, email, user_id)
                 VALUES (:name, :email, :user_id)'
            );
            $customer->execute([
                ':name' => $displayName,
                ':email' => $email,
                ':user_id' => $userId,
            ]);
            $preference = $this->pdo->prepare("INSERT OR IGNORE INTO user_preference (user_id, locale, notifications_enabled) VALUES (:id, 'fr', 1)");
            $preference->execute([':id' => $userId]);
            $this->audit->record($userId, 'user', $userId, 'created');
            $this->audit->record($userId, 'customer', (int) $this->pdo->lastInsertId(), 'created');

            $this->pdo->exec('COMMIT');
            $transactionStarted = false;

            return true;
        } catch (\Throwable $exception) {
            if ($transactionStarted) {
                $this->pdo->exec('ROLLBACK');
            }
            throw $exception;
        }
    }

    public function saveEmailVerification(int $id, string $tokenHash, string $expiresAt): bool
    {
        $statement = $this->pdo->prepare('UPDATE "user" SET email_verify_token_hash=:hash, email_verify_expires_at=:expires WHERE id=:id AND email_verified_at IS NULL');
        $statement->execute([':hash'=>$tokenHash, ':expires'=>$expiresAt, ':id'=>$id]);
        return $statement->rowCount() === 1;
    }

    public function findEmailVerification(string $tokenHash): ?array
    {
        $statement = $this->pdo->prepare('SELECT id,email,email_verify_expires_at FROM "user" WHERE email_verify_token_hash=:hash AND email_verified_at IS NULL');
        $statement->execute([':hash'=>$tokenHash]);
        $row=$statement->fetch();
        return $row === false ? null : $row;
    }

    public function confirmEmailVerification(string $tokenHash, string $now): bool
    {
        $statement=$this->pdo->prepare('UPDATE "user" SET email_verified_at=:now,email_verify_token_hash=NULL,email_verify_expires_at=NULL WHERE email_verify_token_hash=:hash AND email_verify_expires_at>:now AND email_verified_at IS NULL');
        $statement->execute([':now'=>$now,':hash'=>$tokenHash]);
        return $statement->rowCount() === 1;
    }

    public function clearEmailVerification(string $tokenHash): void
    {
        $statement=$this->pdo->prepare('UPDATE "user" SET email_verify_token_hash=NULL,email_verify_expires_at=NULL WHERE email_verify_token_hash=:hash');
        $statement->execute([':hash'=>$tokenHash]);
    }

    public function findUnverifiedByEmail(string $email): ?array
    {
        $statement=$this->pdo->prepare('SELECT id,email FROM "user" WHERE email=:email AND email_verified_at IS NULL AND is_active=1');
        $statement->execute([':email'=>$email]);
        $row=$statement->fetch();
        return $row === false ? null : $row;
    }

    public function updatePasswordHash(
        int $id,
        string $passwordHash,
        bool $mustChange,
        ?int $actorId = null,
        ?string $auditAction = null
    ): bool {
        return $this->inTransaction(function () use ($id, $passwordHash, $mustChange, $actorId, $auditAction): bool {
            $statement = $this->pdo->prepare(
                'UPDATE "user"
                 SET password_hash = :password_hash,
                     must_change_password = :must_change_password,
                     session_version = session_version + 1
                 WHERE id = :id'
            );
            $statement->execute([
                ':password_hash' => $passwordHash,
                ':must_change_password' => $mustChange ? 1 : 0,
                ':id' => $id,
            ]);
            if ($statement->rowCount() !== 1) {
                return false;
            }
            if ($auditAction !== null) {
                $this->audit->record($actorId, 'user', $id, $auditAction);
            }

            return true;
        });
    }

    public function resetPasswordDirectly(int $id, string $passwordHash): bool
    {
        return $this->inTransaction(function () use ($id, $passwordHash): bool {
            $statement = $this->pdo->prepare(
                'UPDATE "user"
                 SET password_hash = :password_hash,
                     must_change_password = 0,
                     session_version = session_version + 1,
                     password_reset_token_hash = NULL,
                     password_reset_expires_at = NULL
                 WHERE id = :id AND is_active = 1'
            );
            $statement->execute([':password_hash' => $passwordHash, ':id' => $id]);
            if ($statement->rowCount() !== 1) {
                return false;
            }
            $this->audit->record(null, 'user', $id, 'password_changed');

            return true;
        });
    }

    public function updateRole(int $id, string $role): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE "user" SET role = :role WHERE id = :id'
        );
        $statement->execute([
            ':role' => $role,
            ':id' => $id,
        ]);

        return $statement->rowCount() === 1;
    }

    /**
     * Change le rôle sans jamais laisser le système sans administrateur actif : retirer le rôle
     * « administrateur » n'est possible que s'il en reste un autre, actif. La condition est dans
     * la requête elle-même (atomique, pas de course entre deux administrateurs).
     */
    public function updateRoleKeepingAnAdministrator(int $id, string $role, ?int $actorId = null): bool
    {
        return $this->inTransaction(function () use ($id, $role, $actorId): bool {
            $currentRoleQuery = $this->pdo->prepare('SELECT role FROM "user" WHERE id = :id');
            $currentRoleQuery->execute([':id' => $id]);
            $currentRole = $currentRoleQuery->fetchColumn();
            if ($currentRole === false) {
                return false;
            }
            if ($currentRole === $role) {
                return true;
            }

            $statement = $this->pdo->prepare(
                'UPDATE "user" SET role = :role
                 WHERE id = :id
                   AND (
                       role <> \'administrateur\'
                       OR :new_role = \'administrateur\'
                       OR EXISTS (
                           SELECT 1 FROM "user" AS other
                           WHERE other.id <> :other_id
                             AND other.role = \'administrateur\'
                             AND other.is_active = 1
                       )
                   )'
            );
            $statement->execute([
                ':role' => $role,
                ':id' => $id,
                ':new_role' => $role,
                ':other_id' => $id,
            ]);
            if ($statement->rowCount() !== 1) {
                return false;
            }
            $this->audit->record($actorId, 'user', $id, 'role_changed', [
                'role_from' => (string) $currentRole,
                'role_to' => $role,
            ]);

            return true;
        });
    }

    public function updateProfile(int $id, string $displayName, string $locale, int $notificationsEnabled): bool
    {
        return $this->inTransaction(function () use ($id, $displayName, $locale, $notificationsEnabled): bool {
            $statement = $this->pdo->prepare(
                'UPDATE "user"
                 SET display_name = :display_name, locale = :locale
                 WHERE id = :id'
            );
            $statement->execute([
                ':display_name' => $displayName,
                ':locale' => $locale,
                ':id' => $id,
            ]);
            if ($statement->rowCount() !== 1) {
                return false;
            }
            $preference = $this->pdo->prepare(
                'INSERT INTO user_preference (user_id, locale, notifications_enabled)
                 VALUES (:id, :locale, :enabled)
                 ON CONFLICT(user_id) DO UPDATE SET locale = excluded.locale,
                     notifications_enabled = excluded.notifications_enabled'
            );
            $preference->execute([':id' => $id, ':locale' => $locale, ':enabled' => $notificationsEnabled]);
            $this->audit->record($id, 'user', $id, 'updated');

            return true;
        });
    }

    public function emailIsInUseByAnotherUser(int $id, string $email): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM "user"
             WHERE id <> :user_id
               AND (email = :current_email OR pending_email = :pending_email)
             LIMIT 1'
        );
        $statement->execute([
            ':user_id' => $id,
            ':current_email' => $email,
            ':pending_email' => $email,
        ]);

        return $statement->fetchColumn() !== false;
    }

    public function savePendingEmailChange(
        int $id,
        string $email,
        string $tokenHash,
        string $expiresAt
    ): bool {
        $statement = $this->pdo->prepare(
            'UPDATE "user"
             SET pending_email = :pending_email,
                 email_change_token_hash = :token_hash,
                 email_change_expires_at = :expires_at
             WHERE id = :user_id
               AND email <> :new_email
               AND NOT EXISTS (
                   SELECT 1 FROM "user" AS other
                   WHERE other.id <> :other_user_id
                     AND (other.email = :candidate_email
                          OR other.pending_email = :candidate_pending_email)
               )'
        );
        $statement->execute([
            ':pending_email' => $email,
            ':token_hash' => $tokenHash,
            ':expires_at' => $expiresAt,
            ':user_id' => $id,
            ':new_email' => $email,
            ':other_user_id' => $id,
            ':candidate_email' => $email,
            ':candidate_pending_email' => $email,
        ]);

        return $statement->rowCount() === 1;
    }

    public function findPendingEmailChangeByToken(string $tokenHash): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, pending_email, email_change_expires_at
             FROM "user"
             WHERE email_change_token_hash = :token_hash
             LIMIT 1'
        );
        $statement->execute([':token_hash' => $tokenHash]);
        $change = $statement->fetch();

        return $change === false ? null : $change;
    }

    public function confirmPendingEmailChange(string $tokenHash, string $now): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE "user"
             SET email = pending_email,
                 email_verified_at = :verified_at,
                 pending_email = NULL,
                 email_change_token_hash = NULL,
                 email_change_expires_at = NULL
             WHERE email_change_token_hash = :token_hash
               AND email_change_expires_at > :now
               AND NOT EXISTS (
                   SELECT 1 FROM "user" AS other
                   WHERE other.id <> "user".id
                     AND (other.email = "user".pending_email
                          OR other.pending_email = "user".pending_email)
               )'
        );
        return $this->inTransaction(function () use ($statement, $tokenHash, $now): bool {
            $userIdQuery = $this->pdo->prepare(
                'SELECT id FROM "user"
                 WHERE email_change_token_hash = :token_hash AND email_change_expires_at > :now'
            );
            $userIdQuery->execute([':token_hash' => $tokenHash, ':now' => $now]);
            $userId = $userIdQuery->fetchColumn();
            if ($userId === false) {
                return false;
            }
            $statement->execute([':token_hash' => $tokenHash, ':now' => $now, ':verified_at' => $now]);
            if ($statement->rowCount() !== 1) {
                return false;
            }
            $this->audit->record((int) $userId, 'user', (int) $userId, 'updated');

            return true;
        });
    }

    public function cancelPendingEmailChange(int $id, string $tokenHash): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE "user"
             SET pending_email = NULL,
                 email_change_token_hash = NULL,
                 email_change_expires_at = NULL
             WHERE id = :id AND email_change_token_hash = :token_hash'
        );
        $statement->execute([':id' => $id, ':token_hash' => $tokenHash]);

        return $statement->rowCount() === 1;
    }

    public function cancelPendingEmailChangeByToken(string $tokenHash): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE "user"
             SET pending_email = NULL,
                 email_change_token_hash = NULL,
                 email_change_expires_at = NULL
             WHERE email_change_token_hash = :token_hash'
        );
        $statement->execute([':token_hash' => $tokenHash]);

        return $statement->rowCount() === 1;
    }

    public function savePasswordResetToken(int $id, string $tokenHash, string $expiresAt): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE "user"
             SET password_reset_token_hash = :token_hash,
                 password_reset_expires_at = :expires_at
             WHERE id = :id AND is_active = 1'
        );
        $statement->execute([
            ':token_hash' => $tokenHash,
            ':expires_at' => $expiresAt,
            ':id' => $id,
        ]);

        return $statement->rowCount() === 1;
    }

    public function findPasswordResetByToken(string $tokenHash): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, email, password_reset_expires_at
             FROM "user"
             WHERE password_reset_token_hash = :token_hash AND is_active = 1
             LIMIT 1'
        );
        $statement->execute([':token_hash' => $tokenHash]);
        $reset = $statement->fetch();

        return $reset === false ? null : $reset;
    }

    public function completePasswordReset(string $tokenHash, string $passwordHash, string $now): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE "user"
             SET password_hash = :password_hash,
                 must_change_password = 0,
                 session_version = session_version + 1,
                 password_reset_token_hash = NULL,
                 password_reset_expires_at = NULL
             WHERE password_reset_token_hash = :token_hash
               AND password_reset_expires_at > :now
               AND is_active = 1'
        );
        return $this->inTransaction(function () use ($statement, $passwordHash, $tokenHash, $now): bool {
            $userIdQuery = $this->pdo->prepare(
                'SELECT id FROM "user"
                 WHERE password_reset_token_hash = :token_hash AND password_reset_expires_at > :now
                   AND is_active = 1'
            );
            $userIdQuery->execute([':token_hash' => $tokenHash, ':now' => $now]);
            $userId = $userIdQuery->fetchColumn();
            if ($userId === false) {
                return false;
            }
            $statement->execute([
                ':password_hash' => $passwordHash,
                ':token_hash' => $tokenHash,
                ':now' => $now,
            ]);
            if ($statement->rowCount() !== 1) {
                return false;
            }
            $this->audit->record(null, 'user', (int) $userId, 'password_changed');

            return true;
        });
    }

    public function cancelPasswordResetByToken(string $tokenHash): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE "user"
             SET password_reset_token_hash = NULL,
                 password_reset_expires_at = NULL
             WHERE password_reset_token_hash = :token_hash'
        );
        $statement->execute([':token_hash' => $tokenHash]);

        return $statement->rowCount() === 1;
    }

    public function listForAdministration(): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, display_name, email, role, is_active, must_change_password, created_at
             FROM "user"
             ORDER BY id DESC'
        );
        $statement->execute();

        return $statement->fetchAll();
    }

    private function inTransaction(callable $callback): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $callback();
            $this->pdo->commit();

            return $result;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}
