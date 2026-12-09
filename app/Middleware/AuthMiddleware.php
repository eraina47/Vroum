<?php

declare(strict_types=1);

namespace Vroum\Middleware;

use Vroum\Repositories\UserRepository;
use Vroum\Support\Session;

final class AuthMiddleware
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly bool $allowForcedPasswordChange = false
    ) {
    }

    public function before(array $params): void
    {
        $userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
        $sessionVersion = filter_var($_SESSION['session_version'] ?? null, FILTER_VALIDATE_INT);
        if ($userId === false || $sessionVersion === false) {
            $this->redirectToLogin();
        }

        $user = $this->users->findById((int) $userId);
        if (
            $user === null
            || (int) $user['is_active'] !== 1
            || (int) $user['session_version'] !== (int) $sessionVersion
        ) {
            Session::logout();
            $this->redirectToLogin();
        }

        $_SESSION['current_user'] = $user;
        if (
            (int) $user['must_change_password'] === 1
            && !$this->allowForcedPasswordChange
        ) {
            header('Location: /profil/mot-de-passe', true, 303);
            exit;
        }
    }

    private function redirectToLogin(): never
    {
        header('Location: /login', true, 303);
        exit;
    }
}
