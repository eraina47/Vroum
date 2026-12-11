<?php

declare(strict_types=1);

namespace Vroum\Middleware;

use Vroum\Support\HttpErrorResponder;
use Vroum\Support\Permissions;

final class RoleMiddleware
{
    public function __construct(
        private readonly string $permission,
        private readonly bool $allowAnonymous = false,
        private readonly bool $publicCatalog = false
    ) {
    }

    public function before(array $params): void
    {
        $user = $_SESSION['current_user'] ?? null;
        $role = is_array($user) && is_string($user['role'] ?? null) ? $user['role'] : null;
        if ($role === null && $this->allowAnonymous && $this->publicCatalog) {
            return;
        }
        if (!Permissions::allows($role, $this->permission)) {
            HttpErrorResponder::forbidden();
            // Arrête la requête : sans cela, le contrôleur s'exécuterait derrière la page 403.
            http_response_code(403);
            exit;
        }
    }
}
