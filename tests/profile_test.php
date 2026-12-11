<?php

declare(strict_types=1);

use Vroum\Repositories\UserRepository;
use Vroum\Services\AuthService;
use Vroum\Services\LoginRateLimiter;
use Vroum\Services\MailTransport;
use Vroum\Services\ProfileService;
use Vroum\Support\Session;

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
    !$users->create('Profil Test', 'profile@example.test', password_hash('strong-password', PASSWORD_DEFAULT))
    || !$users->create('Other User', 'other@example.test', password_hash('other-password', PASSWORD_DEFAULT))
) {
    throw new RuntimeException('Impossible de créer les utilisateurs de test.');
}
$user = $users->findByEmail('profile@example.test');
$other = $users->findByEmail('other@example.test');
if ($user === null || $other === null) {
    throw new RuntimeException('Utilisateur de test introuvable.');
}
$userId = (int) $user['id'];
if (!$users->updateRole($userId, 'administrateur')) {
    throw new RuntimeException('Impossible de préparer le rôle du compte de test.');
}

$mailer = new class implements MailTransport {
    public array $messages = [];
    public bool $available = true;

    public function send(string $recipient, string $subject, string $body): bool
    {
        $this->messages[] = compact('recipient', 'subject', 'body');
        return $this->available;
    }
};
$service = new ProfileService($users, $mailer, 'http://127.0.0.1:8000');

if ($service->updatePersonalInformation($userId, [
    'display_name' => 'Nouveau nom',
    'locale' => 'en',
    'notifications_enabled' => '0',
]) !== 'updated') {
    throw new RuntimeException('La mise à jour des informations personnelles a échoué.');
}
$profile = $users->findById($userId);
if (
    $profile === null
    || $profile['display_name'] !== 'Nouveau nom'
    || $profile['locale'] !== 'en'
    || (int) $profile['notifications_enabled'] !== 0
    || $profile['role'] !== 'administrateur'
    || array_key_exists('password_hash', $profile)
    || array_key_exists('email_change_token_hash', $profile)
) {
    throw new RuntimeException('Le profil enregistré ou ses champs exposés sont incorrects.');
}

if ($service->updatePersonalInformation($userId, [
    'display_name' => 'Nom invalide', 'locale' => 'fr', 'notifications_enabled' => 'yes',
]) !== 'invalid_fields') {
    throw new RuntimeException('Une valeur de notification invalide a été acceptée.');
}

if ($service->updatePersonalInformation($userId, [
    'display_name' => 'Role forgery',
    'locale' => 'fr',
    'role' => 'utilisateur',
]) !== 'invalid_fields') {
    throw new RuntimeException('Le champ role a été accepté dans la mise à jour du profil.');
}
$profile = $users->findById($userId);
if ($profile === null || $profile['role'] !== 'administrateur') {
    throw new RuntimeException('Une tentative de falsification du rôle a modifié le compte.');
}
$auth = new AuthService($users, new LoginRateLimiter($pdo));
if ($auth->changePassword($userId, 'wrong-password', 'new-valid-password-123') !== false) {
    throw new RuntimeException('Un changement de mot de passe avec un ancien mot de passe incorrect a été accepté.');
}
if ($service->requestEmailChange($userId, 'other@example.test', 'strong-password') !== 'email_unavailable') {
    throw new RuntimeException('Une adresse déjà utilisée a été acceptée.');
}
if ($service->requestEmailChange($userId, 'not-an-email', 'strong-password') !== 'invalid_email') {
    throw new RuntimeException('Une adresse e-mail invalide a été acceptée.');
}
if ($service->requestEmailChange($userId, 'valid@example.test', 'wrong-password') !== 'current_password_invalid') {
    throw new RuntimeException('Une demande de changement sans mot de passe correct a été acceptée.');
}
if ($mailer->messages !== []) {
    throw new RuntimeException('Un e-mail est parti pour une demande refusée.');
}

if ($service->requestEmailChange($userId, ' New.Address@example.test ', 'strong-password') !== 'email_sent') {
    throw new RuntimeException('La demande de changement d’adresse n’a pas été envoyée.');
}
$profile = $users->findById($userId);
$message = $mailer->messages[0] ?? null;
if (
    $profile === null
    || $profile['email'] !== 'profile@example.test'
    || $profile['pending_email'] !== 'new.address@example.test'
    || !is_array($message)
    || $message['recipient'] !== 'new.address@example.test'
    || !str_contains($message['body'], '/profil/email/confirmation?token=')
    || preg_match('/token=([a-f0-9]{64})/', $message['body'], $matches) !== 1
) {
    throw new RuntimeException('Le changement d’adresse n’est pas resté en attente de confirmation.');
}
$token = $matches[1];
$tokenHashQuery = $pdo->prepare('SELECT email_change_token_hash FROM "user" WHERE id = :id');
$tokenHashQuery->execute([':id' => $userId]);
if ($tokenHashQuery->fetchColumn() !== hash('sha256', $token)) {
    throw new RuntimeException('Le jeton de confirmation n’est pas stocké sous forme hachée.');
}

if ($service->confirmEmailChange($token) !== 'email_confirmed') {
    throw new RuntimeException('La confirmation de la nouvelle adresse a échoué.');
}
$profile = $users->findById($userId);
if (
    $profile === null
    || $profile['email'] !== 'new.address@example.test'
    || $profile['pending_email'] !== null
    || $service->confirmEmailChange($token) !== 'invalid_token'
) {
    throw new RuntimeException('Le jeton de confirmation n’est pas à usage unique.');
}

if ($service->requestEmailChange($userId, 'expired@example.test', 'strong-password') !== 'email_sent') {
    throw new RuntimeException('Impossible de préparer le test de jeton expiré.');
}
$expiredToken = '';
if (preg_match('/token=([a-f0-9]{64})/', $mailer->messages[1]['body'], $matches) === 1) {
    $expiredToken = $matches[1];
}
$expire = $pdo->prepare(
    'UPDATE "user" SET email_change_expires_at = :expired WHERE id = :id'
);
$expire->execute([':expired' => gmdate('Y-m-d H:i:s', time() - 1), ':id' => $userId]);
if ($expiredToken === '' || $service->confirmEmailChange($expiredToken) !== 'expired_token') {
    throw new RuntimeException('Un jeton expiré n’a pas été refusé.');
}

$mailer->available = false;
if ($service->requestEmailChange($userId, 'not-sent@example.test', 'strong-password') !== 'mail_unavailable') {
    throw new RuntimeException('Un échec d’envoi n’a pas été signalé.');
}
$profile = $users->findById($userId);
if ($profile === null || $profile['pending_email'] !== null) {
    throw new RuntimeException('Une demande non envoyée a laissé un jeton actif.');
}

Session::start();
Session::authenticate($userId, (int) $profile['session_version']);
Session::logout();
Session::start();
$authAfterLogout = new AuthService($users, new LoginRateLimiter($pdo));
if (!$authAfterLogout->login('new.address@example.test', 'strong-password', '127.0.0.1')) {
    throw new RuntimeException('La connexion après déconnexion a échoué.');
}
$userAfterNewLogin = $users->findByEmail('new.address@example.test');
if ($userAfterNewLogin === null || $userAfterNewLogin['locale'] !== 'en' || (int) $userAfterNewLogin['notifications_enabled'] !== 0) {
    throw new RuntimeException('Les préférences ne sont pas rechargées depuis la base après une nouvelle session.');
}
$profileAfterLogout = $users->findById($userId);
if ($profileAfterLogout === null || $profileAfterLogout['locale'] !== 'en' || (int) $profileAfterLogout['notifications_enabled'] !== 0) {
    throw new RuntimeException('La préférence de langue n’a pas survécu à la déconnexion.');
}

echo "Tests du profil et de la confirmation e-mail réussis.\n";
