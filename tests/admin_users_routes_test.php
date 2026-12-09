<?php

declare(strict_types=1);

use Vroum\Repositories\UserRepository;
use Vroum\Services\AuthService;
use Vroum\Services\LoginRateLimiter;

/*
 * Administration des comptes (/admin/utilisateurs…, permission manage_accounts) :
 * un gestionnaire reçoit 403 sur toutes les routes, un administrateur ne peut ni se retirer
 * son propre rôle ni retirer le dernier administrateur actif.
 */

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
require $root . '/database/cli_bootstrap.php';
require __DIR__ . '/support/route_harness.php';

$databaseFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_admin_' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('VROUM_DB_PATH=' . $databaseFile);
$pdo = connect_database();
$users = new UserRepository($pdo);

$password = 'mot-de-passe-test-12';
$hash = password_hash($password, PASSWORD_DEFAULT);
foreach ([
    'admin@test.example' => ['Admin', 'administrateur'],
    'admin2@test.example' => ['Admin Deux', 'administrateur'],
    'manager@test.example' => ['Gestionnaire', 'gestionnaire'],
    'alice@test.example' => ['Alice', 'utilisateur'],
    'user@test.example' => ['Simple', 'utilisateur'],
] as $email => [$name, $role]) {
    $users->create($name, $email, $hash);
    if (!$users->updateRole((int) $users->findByEmail($email)['id'], $role)) {
        throw new RuntimeException('Impossible de préparer ' . $email);
    }
}
$id = static fn (string $email): int => (int) $users->findByEmail($email)['id'];
$row = static fn (int $userId): array => $pdo->query('SELECT * FROM "user" WHERE id = ' . $userId)->fetch();
$adminId = $id('admin@test.example');
$admin2Id = $id('admin2@test.example');
$aliceId = $id('alice@test.example');

[$server, $baseUrl] = start_test_server($root, $databaseFile);
try {
    // 1. Accès refusé aux non-administrateurs ------------------------------------------------
    echo "\nAccès\n";
    $routes = [
        ['GET', '/admin/utilisateurs'],
        ['POST', '/admin/utilisateurs/' . $aliceId . '/role'],
        ['POST', '/admin/utilisateurs/' . $aliceId . '/reset-password'],
        ['GET', '/admin/utilisateurs/' . $aliceId . '/reset-result'],
    ];
    $anonymous = new Browser($baseUrl);
    foreach ($routes as [$method, $path]) {
        $result = $anonymous->request($method, $path, ['role' => 'administrateur']);
        check($result['status'] === 303 && $result['location'] === '/login', "$method $path sans connexion : redirigé vers /login");
    }

    $before = $row($aliceId);
    foreach (['manager@test.example' => 'gestionnaire', 'user@test.example' => 'utilisateur'] as $email => $label) {
        $browser = new Browser($baseUrl);
        $browser->login($email, $password);
        $csrf = $browser->csrf('/accueil');
        foreach ($routes as [$method, $path]) {
            $result = $browser->request($method, $path, ['_csrf' => $csrf, 'role' => 'administrateur']);
            check($result['status'] === 403, "$label : $method $path reçoit 403");
        }
        check($row($aliceId)['role'] === $before['role'] && $row($aliceId)['password_hash'] === $before['password_hash'], "$label : aucun compte n’a été modifié");
        $self = $browser->request('POST', '/admin/utilisateurs/' . $id($email) . '/role', ['_csrf' => $csrf, 'role' => 'administrateur']);
        check($self['status'] === 403 && $row($id($email))['role'] === $label, "$label : impossible de se promouvoir administrateur");
        check(!str_contains($browser->request('GET', '/accueil')['body'], '/admin/utilisateurs'), "$label : le menu n’affiche pas le lien d’administration");
    }

    // 2. Administrateur ---------------------------------------------------------------------
    echo "\nAdministrateur\n";
    $admin = new Browser($baseUrl);
    $admin->login('admin@test.example', $password);
    $page = $admin->request('GET', '/admin/utilisateurs');
    check($page['status'] === 200 && str_contains($page['body'], 'Gestion des comptes'), 'GET /admin/utilisateurs : 200');
    $menu = $admin->request('GET', '/accueil')['body'];
    check(
        preg_match('#Demandes de réinitialisation</a>\s*<a class="nav-link" href="/admin/utilisateurs">#', $menu) === 1,
        'le lien du menu est à côté de « Demandes de réinitialisation »'
    );
    $csrf = $admin->csrf('/admin/utilisateurs');

    $result = $admin->request('POST', '/admin/utilisateurs/' . $aliceId . '/role', ['_csrf' => 'invalide', 'role' => 'gestionnaire']);
    check($result['status'] === 400 && $row($aliceId)['role'] === 'utilisateur', 'jeton CSRF invalide : refusé (400)');
    $result = $admin->request('POST', '/admin/utilisateurs/' . $aliceId . '/role', ['_csrf' => $csrf, 'role' => 'superadmin']);
    check($result['status'] === 422 && $row($aliceId)['role'] === 'utilisateur', 'rôle hors liste : refusé');
    $result = $admin->request('POST', '/admin/utilisateurs/' . $aliceId . '/role', ['_csrf' => $csrf, 'role' => 'gestionnaire', 'is_active' => '0']);
    check($result['status'] === 422 && $row($aliceId)['role'] === 'utilisateur', 'champ supplémentaire : refusé');
    $result = $admin->request('POST', '/admin/utilisateurs/99999/role', ['_csrf' => $csrf, 'role' => 'gestionnaire']);
    check($result['status'] === 404, 'compte inconnu : 404');
    $result = $admin->request('POST', '/admin/utilisateurs/' . $aliceId . '/role', ['_csrf' => $csrf, 'role' => 'gestionnaire']);
    check($result['status'] === 303 && $result['location'] === '/admin/utilisateurs' && $row($aliceId)['role'] === 'gestionnaire', 'changement de rôle d’un autre compte accepté');

    // 3. Garde-fous --------------------------------------------------------------------------
    echo "\nGarde-fous\n";
    $result = $admin->request('POST', '/admin/utilisateurs/' . $adminId . '/role', ['_csrf' => $csrf, 'role' => 'utilisateur']);
    check($result['status'] === 422 && $row($adminId)['role'] === 'administrateur', 'un administrateur ne peut pas se retirer son propre rôle');
    check(str_contains($result['body'], 'propre rôle'), 'le message explique le refus');
    $result = $admin->request('POST', '/admin/utilisateurs/' . $adminId . '/reset-password', ['_csrf' => $csrf]);
    check($result['status'] === 422 && (int) $row($adminId)['must_change_password'] === 0, 'un administrateur ne peut pas réinitialiser son propre mot de passe ici');

    // Dernier administrateur : l'autre administrateur est désactivé, donc « admin » est le dernier actif.
    $pdo->exec('UPDATE "user" SET is_active = 0 WHERE id = ' . $admin2Id);
    $auth = new AuthService($users, new LoginRateLimiter($pdo));
    check($auth->changeRole($adminId, 'utilisateur') === false && $row($adminId)['role'] === 'administrateur', 'service : le dernier administrateur actif ne peut pas être rétrogradé');
    check($auth->changeRole($admin2Id, 'utilisateur') === true, 'service : un administrateur désactivé peut être rétrogradé (il n’est pas actif)');
    $pdo->exec('UPDATE "user" SET is_active = 1, role = \'administrateur\' WHERE id = ' . $admin2Id);

    // Deux administrateurs : le premier retrait passe, le second (dernier) est refusé.
    check($auth->changeRole($admin2Id, 'gestionnaire') === true, 'service : avec deux administrateurs actifs, un retrait est possible');
    check($auth->changeRole($adminId, 'gestionnaire') === false, 'service : le retrait du dernier administrateur est ensuite refusé');
    check($row($adminId)['role'] === 'administrateur', 'il reste au moins un administrateur');
    check($auth->changeRole($adminId, 'administrateur') === true, 'conserver le rôle administrateur reste possible');

    // Via HTTP : un administrateur retire un autre administrateur (il en reste un, lui-même).
    $pdo->exec('UPDATE "user" SET role = \'administrateur\' WHERE id = ' . $admin2Id);
    $result = $admin->request('POST', '/admin/utilisateurs/' . $admin2Id . '/role', ['_csrf' => $csrf, 'role' => 'utilisateur']);
    check($result['status'] === 303 && $row($admin2Id)['role'] === 'utilisateur', 'HTTP : retirer un autre administrateur est accepté tant qu’il en reste un');

    // 4. Réinitialisation du mot de passe ----------------------------------------------------
    echo "\nRéinitialisation\n";
    $hashBefore = $row($aliceId)['password_hash'];
    $result = $admin->request('POST', '/admin/utilisateurs/' . $aliceId . '/reset-password', ['_csrf' => 'invalide']);
    check($result['status'] === 400 && $row($aliceId)['password_hash'] === $hashBefore, 'reset avec CSRF invalide : refusé');
    $result = $admin->request('POST', '/admin/utilisateurs/' . $aliceId . '/reset-password', ['_csrf' => $csrf]);
    check($result['status'] === 303 && $result['location'] === '/admin/utilisateurs/' . $aliceId . '/reset-result', 'reset accepté : redirection vers reset-result');
    check($row($aliceId)['password_hash'] !== $hashBefore && (int) $row($aliceId)['must_change_password'] === 1, 'mot de passe remplacé, changement imposé');
    $shown = $admin->request('GET', '/admin/utilisateurs/' . $aliceId . '/reset-result');
    check($shown['status'] === 200 && str_contains($shown['body'], '<code>'), 'GET reset-result affiche le mot de passe temporaire');
    $again = $admin->request('GET', '/admin/utilisateurs/' . $aliceId . '/reset-result');
    check($again['status'] === 303 && $again['location'] === '/admin/utilisateurs', 'le mot de passe temporaire n’est affiché qu’une fois');

    echo "\nAdministration des comptes : tous les tests sont passés.\n";
} finally {
    proc_terminate($server);
    proc_close($server);
    @unlink($databaseFile);
}
