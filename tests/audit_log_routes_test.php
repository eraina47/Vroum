<?php

declare(strict_types=1);

use Vroum\Repositories\RecordRepository;
use Vroum\Repositories\UserRepository;
use Vroum\Services\AuditLogService;
use Vroum\Services\AuthService;
use Vroum\Services\LoginRateLimiter;
use Vroum\Support\Session;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
require $root . '/database/cli_bootstrap.php';
require __DIR__ . '/support/route_harness.php';

$databaseFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_audit_' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('VROUM_DB_PATH=' . $databaseFile);
$pdo = connect_database();
$audit = new AuditLogService($pdo);
$users = new UserRepository($pdo, $audit);
$password = 'mot-de-passe-test-12';
$hash = password_hash($password, PASSWORD_DEFAULT);

foreach ([
    'admin@test.example' => ['Administrateur', 'administrateur'],
    'manager@test.example' => ['Gestionnaire', 'gestionnaire'],
    'member@test.example' => ['Membre', 'utilisateur'],
] as $email => [$name, $role]) {
    $users->create($name, $email, $hash);
    $account = $users->findByEmail($email);
    if ($account === null || !$users->updateRole((int) $account['id'], $role)) {
        throw new RuntimeException('Impossible de préparer ' . $email);
    }
}
$adminId = (int) $users->findByEmail('admin@test.example')['id'];
$managerId = (int) $users->findByEmail('manager@test.example')['id'];
$memberId = (int) $users->findByEmail('member@test.example')['id'];

for ($index = 1; $index <= 26; $index++) {
    $audit->record($memberId, 'product', $index, 'created');
    $eventId = (int) $pdo->lastInsertId();
    $setDate = $pdo->prepare('UPDATE audit_log SET created_at = :created_at WHERE id = :id');
    $setDate->execute([
        ':created_at' => sprintf('2025-01-15T12:%02d:00Z', $index),
        ':id' => $eventId,
    ]);
}

$record = new RecordRepository($pdo, $audit);
$customer = ['name' => 'Journal test', 'email' => null, 'phone' => null, 'address' => null];
$customerId = $record->createCustomer($customer, null, $adminId);
$record->updateCustomer($customerId, array_merge($customer, ['name' => 'Journal modifié']), null, $adminId);
$record->softDelete('customers', $customerId, null, $adminId);
$record->restore('customers', $customerId, null, $adminId);
$record->softDelete('customers', $customerId, null, $adminId);
$record->purge('customers', $customerId, $adminId);

$auth = new AuthService($users, new LoginRateLimiter($pdo));
$resetPassword = $auth->resetPasswordByAdministrator($memberId, $adminId);
Session::start();
if (
    $resetPassword === null
    || !$auth->changePassword($memberId, $resetPassword, 'nouveau-mot-de-passe-test-34')
    || !$auth->changeRole($memberId, 'gestionnaire', $adminId)
) {
    throw new RuntimeException('Impossible de préparer les événements de compte.');
}
session_write_close();

[$server, $baseUrl] = start_test_server($root, $databaseFile);
try {
    echo "\nAccès\n";
    $anonymous = new Browser($baseUrl);
    $result = $anonymous->request('GET', '/admin/journal');
    check($result['status'] === 303 && $result['location'] === '/login', 'journal sans connexion : redirigé vers /login');

    $manager = new Browser($baseUrl);
    $manager->login('manager@test.example', $password);
    check($manager->request('GET', '/admin/journal')['status'] === 403, 'gestionnaire : accès au journal refusé');

    $admin = new Browser($baseUrl);
    $admin->login('admin@test.example', $password);
    $page = $admin->request('GET', '/admin/journal');
    check($page['status'] === 200 && str_contains($page['body'], 'Journal d’audit'), 'administrateur : journal affiché');

    echo "\nFiltres et pagination\n";
    $filters = http_build_query([
        'user_id' => $memberId,
        'action' => 'created',
        'from' => '2025-01-15',
        'to' => '2025-01-15',
    ]);
    $filtered = $admin->request('GET', '/admin/journal?' . $filters);
    check($filtered['status'] === 200 && str_contains($filtered['body'], '26 événement(s)'), 'filtre utilisateur/action/date : 26 résultats');
    check(str_contains($filtered['body'], 'page 1 sur 2'), 'pagination limitée à 25 événements');
    check(
        str_contains($filtered['body'], 'user_id=' . $memberId)
        && str_contains($filtered['body'], 'action=created')
        && str_contains($filtered['body'], 'from=2025-01-15')
        && str_contains($filtered['body'], 'to=2025-01-15'),
        'les filtres sont conservés dans le lien de page suivante'
    );
    $secondPage = $admin->request('GET', '/admin/journal?' . $filters . '&page=2');
    check(
        $secondPage['status'] === 200 && str_contains($secondPage['body'], 'page 2 sur 2'),
        'la deuxième page est accessible'
    );
    check(
        preg_match('/Véhicule\s+#1/', $secondPage['body']) === 1,
        'la deuxième page affiche le dernier événement filtré'
    );

    $csrf = $anonymous->csrf('/login');
    $anonymous->request('POST', '/login', [
        '_csrf' => $csrf,
        'email' => 'member@test.example',
        'password' => 'secret-login-qui-ne-doit-pas-etre-audite',
    ]);
    $actions = $pdo->query('SELECT action FROM audit_log')->fetchAll(PDO::FETCH_COLUMN);
    $details = $pdo->query('SELECT COALESCE(details, \'\') FROM audit_log')->fetchAll(PDO::FETCH_COLUMN);
    check(in_array('login_success', $actions, true), 'connexion réussie enregistrée');
    check(in_array('login_failed', $actions, true), 'connexion échouée enregistrée');
    check(in_array('password_changed', $actions, true), 'réinitialisation de mot de passe enregistrée');
    foreach (['created', 'updated', 'soft_deleted', 'restored', 'purge', 'role_changed'] as $action) {
        check(in_array($action, $actions, true), 'action ' . $action . ' enregistrée');
    }
    $serializedAudit = json_encode($details, JSON_THROW_ON_ERROR);
    check(
        !str_contains($serializedAudit, 'secret-login-qui-ne-doit-pas-etre-audite')
        && !str_contains($serializedAudit, (string) $resetPassword),
        'aucun mot de passe ni jeton de réinitialisation dans les détails d’audit'
    );

    echo "\nJournal d’audit : tous les tests sont passés.\n";
} finally {
    proc_terminate($server);
    proc_close($server);
    @unlink($databaseFile);
}
