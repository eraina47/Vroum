<?php

declare(strict_types=1);

use Vroum\Repositories\UserRepository;
use Vroum\Services\AdminPasswordResetRequestService;
use Vroum\Services\LoginRateLimiter;
use Vroum\Services\MailTransport;
use Vroum\Services\PasswordResetService;

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');
$schema = file_get_contents(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql');
if ($schema === false) {
    throw new RuntimeException('Impossible de lire database/schema.sql.');
}
$pdo->exec($schema);

$users = new UserRepository($pdo);
if (
    !$users->create('Reset Test', 'reset@example.test', password_hash('old-password-value', PASSWORD_DEFAULT))
    || !$users->create('Rate Test', 'rate@example.test', password_hash('old-password-value', PASSWORD_DEFAULT))
    || !$users->create('Approval Test', 'approval@example.test', password_hash('old-password-value', PASSWORD_DEFAULT))
    || !$users->create('Mail Failure Test', 'mail-failure@example.test', password_hash('old-password-value', PASSWORD_DEFAULT))
) {
    throw new RuntimeException('Impossible de créer les utilisateurs de test.');
}

$mailer = new class implements MailTransport {
    public array $messages = [];
    public bool $fail = false;

    public function send(string $recipient, string $subject, string $body): bool
    {
        $this->messages[] = compact('recipient', 'subject', 'body');
        return !$this->fail;
    }
};
$service = new PasswordResetService(
    $users,
    new LoginRateLimiter($pdo),
    $mailer,
    'http://127.0.0.1:8000'
);

if ($service->request(' RESET@example.test ', '192.0.2.21') !== 'request_processed') {
    throw new RuntimeException('La demande de réinitialisation valide a échoué.');
}
$message = $mailer->messages[0] ?? null;
if (
    !is_array($message)
    || $message['recipient'] !== 'reset@example.test'
    || preg_match('/\/reset-password\/([a-f0-9]{64})/', $message['body'], $matches) !== 1
) {
    throw new RuntimeException('Le courriel de réinitialisation ou son lien est incorrect.');
}
$token = $matches[1];
$storedReset = $pdo->query(
    'SELECT password_reset_token_hash, password_reset_expires_at, session_version
     FROM "user" WHERE email = "reset@example.test"'
)->fetch();
if (
    $storedReset === false
    || $storedReset['password_reset_token_hash'] !== hash('sha256', $token)
    || $storedReset['password_reset_token_hash'] === $token
    || abs(strtotime($storedReset['password_reset_expires_at'] . ' UTC') - (time() + 3600)) > 2
    || $service->tokenState($token) !== 'valid'
) {
    throw new RuntimeException('Le jeton n’est pas haché, expiré au bon moment ou reconnu valide.');
}

if ($service->reset($token, 'short', 'short', 'reset@example.test') !== 'invalid_password') {
    throw new RuntimeException('Un mot de passe trop court a été accepté.');
}
if ($service->reset($token, 'new-password-value', 'new-password-value', 'wrong@example.test') !== 'email_mismatch') {
    throw new RuntimeException('Un e-mail incorrect a été accepté pour réinitialiser le mot de passe.');
}
if ($service->reset(
    $token,
    'new-password-value',
    'different-password-value',
    'reset@example.test'
) !== 'password_mismatch') {
    throw new RuntimeException('Une confirmation de mot de passe incorrecte a été acceptée.');
}
if ($service->tokenState($token) !== 'valid') {
    throw new RuntimeException('Une erreur de validation a consommé le jeton.');
}
if ($service->reset($token, 'new-password-value', 'new-password-value', 'reset@example.test') !== 'password_reset') {
    throw new RuntimeException('Un jeton valide n’a pas réinitialisé le mot de passe.');
}
$userAfterReset = $users->findByEmail('reset@example.test');
if (
    $userAfterReset === null
    || !password_verify('new-password-value', $userAfterReset['password_hash'])
    || (int) $userAfterReset['session_version'] !== 1
    || $service->reset(
        $token,
        'another-new-password',
        'another-new-password',
        'reset@example.test'
    ) !== 'invalid_token'
) {
    throw new RuntimeException('Le mot de passe, la version de session ou l’usage unique est incorrect.');
}
$clearedToken = $pdo->query(
    'SELECT password_reset_token_hash, password_reset_expires_at
     FROM "user" WHERE email = "reset@example.test"'
)->fetch();
if (
    $clearedToken === false
    || $clearedToken['password_reset_token_hash'] !== null
    || $clearedToken['password_reset_expires_at'] !== null
) {
    throw new RuntimeException('Le jeton utilisé n’a pas été invalidé.');
}

if ($service->request('reset@example.test', '192.0.2.22') !== 'request_processed') {
    throw new RuntimeException('La préparation du jeton expiré a échoué.');
}
if (preg_match('/\/reset-password\/([a-f0-9]{64})/', $mailer->messages[1]['body'], $matches) !== 1) {
    throw new RuntimeException('Le jeton expiré de test est absent du courriel.');
}
$expiredToken = $matches[1];
$expireToken = $pdo->prepare(
    'UPDATE "user" SET password_reset_expires_at = :expires_at WHERE email = :email'
);
$expireToken->execute([
    ':expires_at' => gmdate('Y-m-d H:i:s', time() - 1),
    ':email' => 'reset@example.test',
]);
if (
    $service->reset(
        $expiredToken,
        'expired-token-password',
        'expired-token-password',
        'reset@example.test'
    ) !== 'expired_token'
    || $service->reset(
        $expiredToken,
        'expired-token-password',
        'expired-token-password',
        'reset@example.test'
    ) !== 'invalid_token'
) {
    throw new RuntimeException('Un jeton expiré ou réutilisé après expiration a été accepté.');
}

$messagesBeforeUnknown = count($mailer->messages);
if (
    $service->request('unknown@example.test', '192.0.2.23') !== 'request_processed'
    || count($mailer->messages) !== $messagesBeforeUnknown
) {
    throw new RuntimeException('La demande pour un e-mail inconnu n’a pas reçu le résultat neutre attendu.');
}

for ($attempt = 0; $attempt < 6; $attempt++) {
    if ($service->request('rate@example.test', '192.0.2.24') !== 'request_processed') {
        throw new RuntimeException('La réponse de demande a révélé le résultat de la limite.');
    }
}
if (count($mailer->messages) !== $messagesBeforeUnknown + 5) {
    throw new RuntimeException('La limite de tentatives de réinitialisation ne bloque pas les demandes répétées.');
}

$adminRequests = new AdminPasswordResetRequestService(
    $pdo,
    $users,
    new LoginRateLimiter($pdo),
    $service
);
if ($adminRequests->request('approval@example.test', '192.0.2.25') !== 'request_processed') {
    throw new RuntimeException('La demande de réinitialisation à valider a échoué.');
}
$pendingRequests = $adminRequests->pending();
if (count($pendingRequests) !== 1 || $pendingRequests[0]['email'] !== 'approval@example.test') {
    throw new RuntimeException('La demande en attente n’apparaît pas dans la file administrateur.');
}
if ($adminRequests->approve((int) $pendingRequests[0]['id']) !== 'link_sent') {
    throw new RuntimeException('L’approbation administrateur n’a pas envoyé le lien.');
}
$approvalMessage = $mailer->messages[count($mailer->messages) - 1] ?? null;
if (
    !is_array($approvalMessage)
    || $approvalMessage['recipient'] !== 'approval@example.test'
    || preg_match('/\/reset-password\/([a-f0-9]{64})/', $approvalMessage['body'], $matches) !== 1
    || $adminRequests->pending() !== []
    || $service->reset($matches[1], 'approved-new-password', 'approved-new-password', 'approval@example.test')
        !== 'password_reset'
) {
    throw new RuntimeException('Le lien approuvé est incorrect ou la demande n’a pas été supprimée.');
}

$mailer->fail = true;
if ($adminRequests->request('mail-failure@example.test', '192.0.2.26') !== 'request_processed') {
    throw new RuntimeException('La demande de réinitialisation de secours a échoué.');
}
$failedRequest = $adminRequests->pending();
if (
    count($failedRequest) !== 1
    || $adminRequests->approve((int) $failedRequest[0]['id']) !== 'mail_unavailable'
    || count($adminRequests->pending()) !== 1
) {
    throw new RuntimeException('Une erreur SMTP n’a pas conservé la demande pour réessai.');
}
$mailer->fail = false;
if ($adminRequests->approve((int) $failedRequest[0]['id']) !== 'link_sent') {
    throw new RuntimeException('La demande conservée n’a pas pu être réessayée.');
}

echo "Tests de réinitialisation du mot de passe réussis.\n";
