<?php

declare(strict_types=1);

namespace Vroum\Services;

use PDO;
use Vroum\Repositories\UserRepository;

final class AdminPasswordResetRequestService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly UserRepository $users,
        private readonly LoginRateLimiter $rateLimiter,
        private readonly PasswordResetService $passwordReset
    ) {
    }

    public function request(string $email, string $ipAddress): string
    {
        $email = AuthService::normalizeEmail($email);
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return 'invalid_email';
        }

        $keys = $this->rateLimiter->keys($email, $ipAddress);
        if ($this->rateLimiter->isBlocked($keys)) {
            return 'request_processed';
        }
        $this->rateLimiter->recordFailure($keys);

        $user = $this->users->findByEmail($email);
        if ($user === null || (int) $user['is_active'] !== 1) {
            return 'request_processed';
        }

        $statement = $this->pdo->prepare(
            'INSERT OR IGNORE INTO password_reset_request (user_id) VALUES (:user_id)'
        );
        $statement->execute([':user_id' => $user['id']]);

        return 'request_processed';
    }

    public function pending(): array
    {
        return $this->pdo->query(
            'SELECT r.id, r.requested_at, u.display_name, u.email
             FROM password_reset_request r
             JOIN "user" u ON u.id = r.user_id
             WHERE r.status = \'pending\' AND u.is_active = 1
             ORDER BY r.requested_at ASC, r.id ASC'
        )->fetchAll();
    }

    public function approve(int $requestId): string
    {
        $this->pdo->beginTransaction();
        try {
            $claim = $this->pdo->prepare(
                'UPDATE password_reset_request
                 SET status = \'processing\'
                 WHERE id = :id AND status = \'pending\''
            );
            $claim->execute([':id' => $requestId]);
            if ($claim->rowCount() !== 1) {
                $this->pdo->rollBack();
                return 'request_missing';
            }

            $query = $this->pdo->prepare(
                'SELECT user_id FROM password_reset_request WHERE id = :id LIMIT 1'
            );
            $query->execute([':id' => $requestId]);
            $userId = $query->fetchColumn();
            if ($userId === false) {
                $this->pdo->rollBack();
                return 'request_missing';
            }
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        if (!$this->passwordReset->sendApprovedResetLink((int) $userId)) {
            $retry = $this->pdo->prepare(
                'UPDATE password_reset_request
                 SET status = \'pending\'
                 WHERE id = :id AND status = \'processing\''
            );
            $retry->execute([':id' => $requestId]);

            return 'mail_unavailable';
        }

        $delete = $this->pdo->prepare(
            'DELETE FROM password_reset_request WHERE id = :id AND status = \'processing\''
        );
        $delete->execute([':id' => $requestId]);

        return 'link_sent';
    }
}
