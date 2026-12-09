<?php

declare(strict_types=1);

namespace Vroum\Services;

use Vroum\Repositories\UserRepository;
use Vroum\Support\Session;

final class AuthService
{
    private const ALLOWED_ROLES = ['visiteur', 'utilisateur', 'gestionnaire', 'administrateur'];

    private ?string $dummyPasswordHash = null;

    public function __construct(
        private readonly UserRepository $users,
        private readonly LoginRateLimiter $rateLimiter
    ) {
    }

    public function register(string $displayName, string $email, string $password): bool
    {
        $displayName = trim($displayName);
        $email = self::normalizeEmail($email);
        if (
            $displayName === ''
            || strlen($displayName) > 100
            || strlen($email) > 254
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || !self::isValidPassword($password)
        ) {
            return false;
        }

        return $this->users->create($displayName, $email, $this->hashPassword($password));
    }

    public function login(string $email, string $password, string $ipAddress): bool
    {
        $email = self::normalizeEmail($email);
        $keys = $this->rateLimiter->keys($email, $ipAddress);
        if ($this->rateLimiter->isBlocked($keys)) {
            password_verify($password, $this->dummyPasswordHash());
            return false;
        }

        $user = filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            ? $this->users->findByEmail($email)
            : null;
        $hash = $user['password_hash'] ?? $this->dummyPasswordHash();
        $passwordMatches = password_verify($password, $hash);

        if ($user === null || !$passwordMatches || (int) $user['is_active'] !== 1) {
            $this->rateLimiter->recordFailure($keys);
            return false;
        }

        $this->rateLimiter->clear($keys);
        if (password_needs_rehash(
            $user['password_hash'],
            self::passwordAlgorithm(),
            self::passwordOptions()
        )) {
            if (!$this->users->updatePasswordHash(
                (int) $user['id'],
                $this->hashPassword($password),
                (bool) $user['must_change_password']
            )) {
                throw new \RuntimeException('Impossible de mettre à jour le hash du mot de passe.');
            }
            $user = $this->users->findByEmail($email);
            if ($user === null) {
                throw new \RuntimeException('Le compte connecté est introuvable.');
            }
        }

        Session::authenticate((int) $user['id'], (int) $user['session_version']);
        return true;
    }

    public function changePassword(int $userId, string $currentPassword, string $newPassword): bool
    {
        $user = $this->users->findByEmailForPasswordChange($userId);
        if (
            $user === null
            || !password_verify($currentPassword, $user['password_hash'])
            || !self::isValidPassword($newPassword)
            || password_verify($newPassword, $user['password_hash'])
        ) {
            return false;
        }

        if (!$this->users->updatePasswordHash($userId, $this->hashPassword($newPassword), false)) {
            return false;
        }

        $updatedUser = $this->users->findByEmailForPasswordChange($userId);
        if ($updatedUser === null) {
            return false;
        }
        Session::authenticate($userId, (int) $updatedUser['session_version']);

        return true;
    }

    public function resetPasswordByAdministrator(int $userId): ?string
    {
        if ($this->users->findById($userId) === null) {
            return null;
        }

        $temporaryPassword = bin2hex(random_bytes(16));
        if (!$this->users->updatePasswordHash(
            $userId,
            $this->hashPassword($temporaryPassword),
            true
        )) {
            return null;
        }

        return $temporaryPassword;
    }

    public function changeRole(int $userId, string $role): bool
    {
        if (!in_array($role, self::ALLOWED_ROLES, true)) {
            return false;
        }

        return $this->users->updateRoleKeepingAnAdministrator($userId, $role);
    }

    public static function isValidPassword(string $password): bool
    {
        return strlen($password) >= 12 && strlen($password) <= 128;
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    public static function hashPasswordForStorage(string $password): string
    {
        $hash = password_hash($password, self::passwordAlgorithm(), self::passwordOptions());
        if ($hash === false) {
            throw new \RuntimeException('Impossible de hacher le mot de passe.');
        }

        return $hash;
    }

    private function hashPassword(string $password): string
    {
        return self::hashPasswordForStorage($password);
    }

    private static function passwordAlgorithm(): string|int
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    }

    private static function passwordOptions(): array
    {
        return defined('PASSWORD_ARGON2ID') ? [] : ['cost' => 12];
    }

    private function dummyPasswordHash(): string
    {
        if ($this->dummyPasswordHash === null) {
            $this->dummyPasswordHash = $this->hashPassword(bin2hex(random_bytes(32)));
        }

        return $this->dummyPasswordHash;
    }
}
