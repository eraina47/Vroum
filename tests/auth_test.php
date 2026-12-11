<?php

declare(strict_types=1);

use Vroum\Repositories\UserRepository;
use Vroum\Services\AuthService;
use Vroum\Services\LoginRateLimiter;
use Vroum\Support\Csrf;
use Vroum\Support\Session;

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'cli_bootstrap.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');
$schema = file_get_contents(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql');
if ($schema === false) {
    throw new RuntimeException('Impossible de lire database/schema.sql.');
}
$pdo->exec($schema);

$legacyPdo = new PDO('sqlite::memory:');
$legacyPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$legacyPdo->exec(
    'CREATE TABLE "user" (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        display_name TEXT NOT NULL,
        email TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        role TEXT NOT NULL DEFAULT \'utilisateur\'
            CHECK (role IN (\'utilisateur\', \'gestionnaire\', \'administrateur\')),
        is_active INTEGER NOT NULL DEFAULT 1,
        created_at TEXT NOT NULL DEFAULT (strftime(\'%Y-%m-%dT%H:%M:%fZ\', \'now\'))
    )'
);
$legacyUserInsert = $legacyPdo->prepare(
    'INSERT INTO "user" (display_name, email, password_hash, role)
     VALUES (:display_name, :email, :password_hash, :role)'
);
$legacyUserInsert->execute([
    ':display_name' => 'Legacy Administrator',
    ':email' => 'legacy-admin@example.test',
    ':password_hash' => password_hash('legacy-validation-password', PASSWORD_BCRYPT, ['cost' => 12]),
    ':role' => 'administrateur',
]);
$legacyPdo->exec(
    'CREATE TABLE rental_option (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE
            CHECK (name IN (\'Siège bébé\', \'GPS\', \'Conducteur supplémentaire\', \'Chauffeur\'))
    );
    INSERT INTO rental_option (name) VALUES (\'GPS\'), (\'Siège bébé\');'
);
migrate_database($legacyPdo);
$legacyColumnQuery = $legacyPdo->prepare('PRAGMA table_info("user")');
$legacyColumnQuery->execute();
$legacyColumns = array_column($legacyColumnQuery->fetchAll(), 'name');
$legacyUserQuery = $legacyPdo->prepare(
    'SELECT email, role, must_change_password, session_version, locale
     FROM "user"
     WHERE email = :email
     LIMIT 1'
);
$legacyUserQuery->execute([':email' => 'legacy-admin@example.test']);
$migratedLegacyUser = $legacyUserQuery->fetch();
$migratedOption = $legacyPdo->query(
    'SELECT price_ariary, billing_mode FROM rental_option WHERE name = \'GPS\''
)->fetch();
$removedLegacyOption = $legacyPdo->query(
    'SELECT COUNT(*) FROM rental_option WHERE name = \'Siège bébé\''
)->fetchColumn();
if (
    !in_array('must_change_password', $legacyColumns, true)
    || !in_array('session_version', $legacyColumns, true)
    || !in_array('locale', $legacyColumns, true)
    || !in_array('pending_email', $legacyColumns, true)
    || !in_array('email_change_token_hash', $legacyColumns, true)
    || !in_array('email_change_expires_at', $legacyColumns, true)
    || !in_array('password_reset_token_hash', $legacyColumns, true)
    || !in_array('password_reset_expires_at', $legacyColumns, true)
    || $migratedLegacyUser === false
    || $migratedLegacyUser['role'] !== 'administrateur'
    || (int) $migratedLegacyUser['must_change_password'] !== 0
    || (int) $migratedLegacyUser['session_version'] !== 0
    || $migratedLegacyUser['locale'] !== 'fr'
    || $migratedOption === false
    || (int) $migratedOption['price_ariary'] !== 20000
    || $migratedOption['billing_mode'] !== 'per_day'
    || (int) $removedLegacyOption !== 0
) {
    throw new RuntimeException('La migration des sessions et mots de passe existants a échoué.');
}

Session::start();
$users = new UserRepository($pdo);
$service = new AuthService($users, new LoginRateLimiter($pdo));
$password = 'correct-horse-battery';
$email = 'user@example.test';

if (!$service->register('Test User', $email, $password)) {
    throw new RuntimeException('Inscription valide refusée.');
}
if ($service->register('Duplicate User', $email, $password)) {
    throw new RuntimeException('Une adresse e-mail dupliquée a été acceptée.');
}

$user = $users->findByEmail($email);
if ($user === null || $user['role'] !== 'utilisateur' || (int) $user['is_active'] !== 1) {
    throw new RuntimeException('Le compte inscrit n’a pas le rôle ou l’état par défaut attendu.');
}
$customer = $pdo->prepare('SELECT name, email FROM customer WHERE user_id = :user_id AND supprime_le IS NULL');
$customer->execute([':user_id' => $user['id']]);
$customerProfile = $customer->fetch();
if (
    $customerProfile === false
    || $customerProfile['name'] !== 'Test User'
    || $customerProfile['email'] !== $email
) {
    throw new RuntimeException('La fiche client du compte inscrit n’a pas été créée.');
}
if ($user['password_hash'] === $password || !password_verify($password, $user['password_hash'])) {
    throw new RuntimeException('Le mot de passe n’est pas stocké sous forme de hash valide.');
}

$legacyPasswordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 4]);
$replaceHash = $pdo->prepare(
    'UPDATE "user" SET password_hash = :password_hash WHERE id = :id'
);
$replaceHash->execute([
    ':password_hash' => $legacyPasswordHash,
    ':id' => $user['id'],
]);

$loginSession = session_id();
if (!$service->login($email, $password, '192.0.2.10')) {
    throw new RuntimeException('Connexion valide refusée.');
}
if (session_id() === $loginSession || (int) $_SESSION['user_id'] !== (int) $user['id']) {
    throw new RuntimeException('La session n’a pas été renouvelée à la connexion.');
}
$rehashUser = $users->findByEmail($email);
if (
    $rehashUser === null
    || $rehashUser['password_hash'] === $legacyPasswordHash
    || !password_verify($password, $rehashUser['password_hash'])
    || (int) $rehashUser['session_version'] !== 1
) {
    throw new RuntimeException('Le hash ancien n’a pas été renouvelé après connexion.');
}

$token = Csrf::token();
if (!Csrf::isValid($token) || Csrf::isValid('invalid-token')) {
    throw new RuntimeException('La validation CSRF ne fonctionne pas.');
}

for ($attempt = 0; $attempt < 5; $attempt++) {
    if ($service->login($email, 'incorrect-password', '192.0.2.11')) {
        throw new RuntimeException('Un mot de passe erroné a été accepté.');
    }
}
if ($service->login($email, $password, '192.0.2.11')) {
    throw new RuntimeException('La limite de tentatives de connexion n’a pas bloqué le compte/IP.');
}

$temporaryPassword = $service->resetPasswordByAdministrator((int) $user['id']);
if ($temporaryPassword === null) {
    throw new RuntimeException('La réinitialisation administrateur a échoué.');
}
$userAfterReset = $users->findById((int) $user['id']);
if ($userAfterReset === null || (int) $userAfterReset['must_change_password'] !== 1) {
    throw new RuntimeException('La réinitialisation n’impose pas le changement du mot de passe.');
}
if (!$service->login($email, $temporaryPassword, '192.0.2.12')) {
    throw new RuntimeException('Connexion avec le mot de passe temporaire refusée.');
}
if (!$service->changePassword((int) $user['id'], $temporaryPassword, 'new-correct-password')) {
    throw new RuntimeException('Le remplacement du mot de passe temporaire a échoué.');
}
$userAfterChange = $users->findById((int) $user['id']);
if ($userAfterChange === null || (int) $userAfterChange['must_change_password'] !== 0) {
    throw new RuntimeException('Le mot de passe temporaire est toujours marqué comme actif.');
}

$_SESSION['last_activity'] = time() - 1801;
session_write_close();
Session::start();
if (isset($_SESSION['user_id'])) {
    throw new RuntimeException('La session inactive n’a pas expiré.');
}
Session::logout();

echo "Tests d’authentification réussis.\n";
