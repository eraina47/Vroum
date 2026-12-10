<?php

declare(strict_types=1);

namespace Vroum\Services;

use Vroum\Repositories\UserRepository;

final class PasswordResetService
{
    private const TOKEN_TTL_SECONDS = 3600;

    public function __construct(
        private readonly UserRepository $users,
        private readonly LoginRateLimiter $rateLimiter,
        private readonly MailTransport $mail,
        private readonly string $baseUrl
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

        $this->sendResetLink((int) $user['id'], $email);

        return 'request_processed';
    }

    /**
     * Réinitialisation directe : le client saisit son e-mail, son nouveau mot de passe et sa confirmation.
     * Aucune validation par un administrateur.
     */
    public function resetByEmail(string $email, string $password, string $confirmation, string $ipAddress): string
    {
        $email = AuthService::normalizeEmail($email);
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return 'invalid_email';
        }

        $keys = $this->rateLimiter->keys($email, $ipAddress);
        if ($this->rateLimiter->isBlocked($keys)) {
            return 'too_many_attempts';
        }
        if ($password !== $confirmation) {
            return 'password_mismatch';
        }
        if (!AuthService::isValidPassword($password)) {
            return 'invalid_password';
        }

        $user = $this->users->findByEmail($email);
        if ($user === null || (int) $user['is_active'] !== 1) {
            $this->rateLimiter->recordFailure($keys);
            return 'unknown_account';
        }

        if (!$this->users->resetPasswordDirectly((int) $user['id'], AuthService::hashPasswordForStorage($password))) {
            return 'unknown_account';
        }

        return 'password_reset';
    }

    public function sendApprovedResetLink(int $userId): bool
    {
        $user = $this->users->findById($userId);
        if ($user === null || (int) $user['is_active'] !== 1) {
            return false;
        }

        return $this->sendResetLink($userId, (string) $user['email']);
    }

    public function tokenState(string $token): string
    {
        if (!$this->isTokenFormatValid($token)) {
            return 'invalid_token';
        }

        $tokenHash = hash('sha256', $token);
        $reset = $this->users->findPasswordResetByToken($tokenHash);
        if ($reset === null) {
            return 'invalid_token';
        }

        if (
            !is_string($reset['password_reset_expires_at'])
            || $reset['password_reset_expires_at'] <= gmdate('Y-m-d H:i:s')
        ) {
            $this->users->cancelPasswordResetByToken($tokenHash);
            return 'expired_token';
        }

        return 'valid';
    }

    public function reset(
        string $token,
        string $password,
        string $confirmation,
        string $email
    ): string {
        if (!$this->isTokenFormatValid($token)) {
            return 'invalid_token';
        }

        $tokenHash = hash('sha256', $token);
        $reset = $this->users->findPasswordResetByToken($tokenHash);
        if ($reset === null) {
            return 'invalid_token';
        }

        if (
            !is_string($reset['password_reset_expires_at'])
            || $reset['password_reset_expires_at'] <= gmdate('Y-m-d H:i:s')
        ) {
            $this->users->cancelPasswordResetByToken($tokenHash);
            return 'expired_token';
        }
        if (
            filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || AuthService::normalizeEmail($email) !== AuthService::normalizeEmail((string) $reset['email'])
        ) {
            return 'email_mismatch';
        }
        if ($password !== $confirmation) {
            return 'password_mismatch';
        }
        if (!AuthService::isValidPassword($password)) {
            return 'invalid_password';
        }

        $passwordHash = AuthService::hashPasswordForStorage($password);
        $now = gmdate('Y-m-d H:i:s');
        if ($this->users->completePasswordReset($tokenHash, $passwordHash, $now)) {
            return 'password_reset';
        }

        $currentReset = $this->users->findPasswordResetByToken($tokenHash);
        if (
            $currentReset !== null
            && is_string($currentReset['password_reset_expires_at'])
            && $currentReset['password_reset_expires_at'] <= $now
        ) {
            $this->users->cancelPasswordResetByToken($tokenHash);
            return 'expired_token';
        }

        return 'invalid_token';
    }

    private function sendResetLink(int $userId, string $email): bool
    {
        $baseUrl = $this->validatedBaseUrl();
        if ($baseUrl === null) {
            error_log('Vroum password reset was not sent because VROUM_BASE_URL is invalid.');
            return false;
        }

        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + self::TOKEN_TTL_SECONDS);
        if (!$this->users->savePasswordResetToken($userId, $tokenHash, $expiresAt)) {
            return false;
        }

        $link = $baseUrl . '/reset-password/' . rawurlencode($token);
        $body = "Une demande de réinitialisation du mot de passe a été faite pour votre compte Vroum.\n\n"
            . "Pour choisir un nouveau mot de passe dans les 60 minutes, ouvrez ce lien :\n"
            . $link . "\n\n"
            . "Si vous n'êtes pas à l'origine de cette demande, ignorez ce message.";
        if (!$this->mail->send($email, 'Réinitialiser votre mot de passe Vroum', $body)) {
            $this->users->cancelPasswordResetByToken($tokenHash);
            error_log('Vroum password reset email could not be sent.');
            return false;
        }

        return true;
    }

    private function isTokenFormatValid(string $token): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/D', $token) === 1;
    }

    private function validatedBaseUrl(): ?string
    {
        $parts = parse_url($this->baseUrl);
        if (
            !is_array($parts)
            || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts)) !== []
        ) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        if ($scheme !== 'https' && !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return null;
        }

        return rtrim($this->baseUrl, '/');
    }
}
