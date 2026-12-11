<?php

declare(strict_types=1);

namespace Vroum\Services;

use Vroum\Repositories\UserRepository;

final class ProfileService
{
    private const LOCALES = ['fr', 'en'];
    private const EMAIL_CHANGE_TTL_SECONDS = 1800;

    public function __construct(
        private readonly UserRepository $users,
        private readonly MailTransport $mail,
        private readonly string $baseUrl
    ) {
    }

    public function updatePersonalInformation(int $userId, array $fields): string
    {
        if (
            array_diff(array_keys($fields), ['display_name', 'locale', 'notifications_enabled']) !== []
            || !isset($fields['display_name'], $fields['locale'])
            || !is_string($fields['display_name'])
            || !is_string($fields['locale'])
            || (isset($fields['notifications_enabled']) && !in_array($fields['notifications_enabled'], ['0', '1', 0, 1], true))
        ) {
            return 'invalid_fields';
        }

        $displayName = trim($fields['display_name']);
        $locale = $fields['locale'];
        if ($displayName === '' || strlen($displayName) > 100 || !in_array($locale, self::LOCALES, true)) {
            return 'invalid_fields';
        }

        $notificationsEnabled = (int) ($fields['notifications_enabled'] ?? 0);
        return $this->users->updateProfile($userId, $displayName, $locale, $notificationsEnabled)
            ? 'updated'
            : 'account_missing';
    }

    public function requestEmailChange(int $userId, string $email, string $currentPassword): string
    {
        $email = AuthService::normalizeEmail($email);
        $user = $this->users->findById($userId);
        if ($user === null) {
            return 'account_missing';
        }
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return 'invalid_email';
        }
        $credentials = $this->users->findByEmailForPasswordChange($userId);
        if (
            $credentials === null
            || !password_verify($currentPassword, (string) $credentials['password_hash'])
        ) {
            return 'current_password_invalid';
        }
        if ($email === $user['email']) {
            return 'same_email';
        }
        if ($this->users->emailIsInUseByAnotherUser($userId, $email)) {
            return 'email_unavailable';
        }

        $baseUrl = $this->validatedBaseUrl();
        if ($baseUrl === null) {
            return 'mail_unavailable';
        }

        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + self::EMAIL_CHANGE_TTL_SECONDS);
        if (!$this->users->savePendingEmailChange($userId, $email, $tokenHash, $expiresAt)) {
            return 'email_unavailable';
        }

        $link = $baseUrl . '/profil/email/confirmation?token=' . rawurlencode($token);
        $body = "Une demande de changement d'adresse e-mail a été faite pour votre compte Vroum.\n\n"
            . "Pour confirmer cette adresse dans les 30 minutes, ouvrez ce lien :\n"
            . $link . "\n\n"
            . "Si vous n'êtes pas à l'origine de cette demande, ignorez ce message.";
        if (!$this->mail->send($email, 'Confirm your new Vroum email address', $body)) {
            $this->users->cancelPendingEmailChange($userId, $tokenHash);
            return 'mail_unavailable';
        }

        return 'email_sent';
    }

    public function confirmEmailChange(string $token): string
    {
        if (preg_match('/\A[a-f0-9]{64}\z/D', $token) !== 1) {
            return 'invalid_token';
        }

        $tokenHash = hash('sha256', $token);
        $pending = $this->users->findPendingEmailChangeByToken($tokenHash);
        if ($pending === null) {
            return 'invalid_token';
        }

        $now = gmdate('Y-m-d H:i:s');
        if (
            !is_string($pending['email_change_expires_at'])
            || $pending['email_change_expires_at'] <= $now
        ) {
            $this->users->cancelPendingEmailChangeByToken($tokenHash);
            return 'expired_token';
        }

        if ($this->users->emailIsInUseByAnotherUser((int) $pending['id'], (string) $pending['pending_email'])) {
            $this->users->cancelPendingEmailChangeByToken($tokenHash);
            return 'email_unavailable';
        }

        return $this->users->confirmPendingEmailChange($tokenHash, $now)
            ? 'email_confirmed'
            : 'invalid_token';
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
