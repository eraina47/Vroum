<?php

declare(strict_types=1);

use Vroum\Repositories\UserRepository;
use Vroum\Services\MailTransport;
use Vroum\Services\ProfileService;

/*
 * Routes du profil (/profil…) : authentification + permission manage_profile, jamais de champ
 * « role » accepté, ancien mot de passe obligatoire, changement d'e-mail confirmé par lien.
 * Test de bout en bout sur le vrai serveur PHP et une base SQLite temporaire.
 */

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
require $root . '/database/cli_bootstrap.php';
require __DIR__ . '/support/route_harness.php';

$databaseFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_profile_' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('VROUM_DB_PATH=' . $databaseFile);
$pdo = connect_database();
$users = new UserRepository($pdo);

$password = 'mot-de-passe-test-12';
$hash = password_hash($password, PASSWORD_DEFAULT);
foreach ([
    'alice@test.example' => ['Alice', 'utilisateur'],
    'bob@test.example' => ['Bob', 'utilisateur'],
    'guest@test.example' => ['Visiteur', 'visiteur'],
] as $email => [$name, $role]) {
    $users->create($name, $email, $hash);
    $account = $users->findByEmail($email);
    if ($account === null || !$users->updateRole((int) $account['id'], $role)) {
        throw new RuntimeException('Impossible de préparer le compte ' . $email);
    }
}
$aliceId = (int) $users->findByEmail('alice@test.example')['id'];
$row = static fn (int $id): array => $pdo->query('SELECT * FROM "user" WHERE id = ' . $id)->fetch();
$hashOf = static fn (): string => (string) $row($aliceId)['password_hash'];

[$server, $baseUrl] = start_test_server($root, $databaseFile);
try {
    // 1. Accès -----------------------------------------------------------------------------
    echo "\nAccès\n";
    $anonymous = new Browser($baseUrl);
    foreach (['GET /profil', 'GET /profil/mot-de-passe', 'GET /profil/email/confirmation'] as $route) {
        [$method, $path] = explode(' ', $route);
        $result = $anonymous->request($method, $path);
        check($result['status'] === 303 && $result['location'] === '/login', "$route sans connexion : redirigé vers /login");
    }
    foreach (['POST /profil', 'POST /profil/email', 'POST /profil/mot-de-passe', 'POST /profil/email/confirmation'] as $route) {
        [$method, $path] = explode(' ', $route);
        $result = $anonymous->request($method, $path, ['display_name' => 'x']);
        check($result['status'] === 303 && $result['location'] === '/login', "$route sans connexion : redirigé vers /login");
    }

    $guest = new Browser($baseUrl);
    $guest->login('guest@test.example', $password);
    foreach (['/profil', '/profil/mot-de-passe'] as $path) {
        check($guest->request('GET', $path)['status'] === 403, "GET $path : le rôle visiteur (sans manage_profile) reçoit 403");
    }

    $alice = new Browser($baseUrl);
    $alice->login('alice@test.example', $password);
    $page = $alice->request('GET', '/profil');
    check($page['status'] === 200 && str_contains($page['body'], 'Mon profil'), 'GET /profil : la page du profil s’affiche');
    check(str_contains($page['body'], 'href="/profil">Mon profil</a>'), 'le menu contient le lien « Mon profil »');
    check(
        str_contains($page['body'], 'action="/profil"')
        && str_contains($page['body'], 'action="/profil/email"')
        && str_contains($page['body'], 'href="/profil/mot-de-passe"'),
        'les formulaires et liens de la page pointent vers les routes /profil'
    );
    check(!preg_match('/<(input|select|textarea)[^>]*name="role"/', $page['body']), 'la page ne propose aucun champ « role »');
    check($alice->request('GET', '/profil/mot-de-passe')['status'] === 200, 'GET /profil/mot-de-passe : 200');

    // 2. Profil : champ role falsifié ------------------------------------------------------
    echo "\nProfil et champ role falsifié\n";
    $csrf = $alice->csrf('/profil');
    $result = $alice->request('POST', '/profil', ['_csrf' => $csrf, 'display_name' => 'Alice Modifiée', 'locale' => 'en', 'notifications_enabled' => '0']);
    check($result['status'] === 303 && $result['location'] === '/profil', 'POST /profil valide : redirection vers /profil');
    check($row($aliceId)['display_name'] === 'Alice Modifiée' && $row($aliceId)['locale'] === 'en', 'nom et langue enregistrés');
    check((int) $pdo->query('SELECT notifications_enabled FROM user_preference WHERE user_id = ' . $aliceId)->fetchColumn() === 0, 'préférence de notifications enregistrée dans user_preference');
    $result = $alice->request('POST', '/profil', ['_csrf' => $csrf, 'display_name' => 'Alice Modifiée', 'locale' => 'en', 'notifications_enabled' => 'yes']);
    check($result['status'] === 422 && (int) $pdo->query('SELECT notifications_enabled FROM user_preference WHERE user_id = ' . $aliceId)->fetchColumn() === 0, 'valeur invalide des notifications refusée');

    foreach (['administrateur', 'gestionnaire'] as $forged) {
        $result = $alice->request('POST', '/profil', [
            '_csrf' => $csrf, 'display_name' => 'Pirate', 'locale' => 'fr', 'role' => $forged,
        ]);
        check($result['status'] === 422, "POST /profil avec role=$forged falsifié : refusé (422)");
        check($row($aliceId)['role'] === 'utilisateur', "le rôle reste « utilisateur » après role=$forged");
        check($row($aliceId)['display_name'] === 'Alice Modifiée', 'aucune autre donnée de la requête falsifiée n’est enregistrée');
    }
    $result = $alice->request('POST', '/profil', ['_csrf' => $csrf, 'display_name' => 'Pirate', 'locale' => 'fr', 'role' => ['administrateur']]);
    check($result['status'] === 422 && $row($aliceId)['role'] === 'utilisateur', 'role envoyé comme tableau : refusé, rôle inchangé');
    check($alice->request('GET', '/admin/utilisateurs')['status'] === 403, 'aucun accès administrateur obtenu après la falsification');

    $result = $alice->request('POST', '/profil', ['_csrf' => 'invalide', 'display_name' => 'X', 'locale' => 'fr']);
    check($result['status'] === 400 && $row($aliceId)['display_name'] === 'Alice Modifiée', 'jeton CSRF invalide : refusé (400)');

    $before = $row($aliceId);
    $result = $alice->request('POST', '/profil/email', [
        '_csrf' => $csrf, 'email' => 'alice.nouvelle@test.example', 'current_password' => $password, 'role' => 'administrateur',
    ]);
    $after = $row($aliceId);
    check(
        $result['status'] === 422 && $after['role'] === 'utilisateur' && $after['pending_email'] === null,
        'POST /profil/email avec role falsifié : refusé, aucun changement d’e-mail en attente'
    );

    // 3. Mot de passe : ancien mot de passe obligatoire ------------------------------------
    echo "\nMot de passe\n";
    $newPassword = 'nouveau-mot-de-passe-34';
    $hashBefore = $hashOf();
    $base = ['_csrf' => $csrf, 'new_password' => $newPassword, 'password_confirmation' => $newPassword];

    $result = $alice->request('POST', '/profil/mot-de-passe', $base + ['current_password' => 'mauvais-ancien-mot-de-passe']);
    check($result['status'] === 422 && $hashOf() === $hashBefore, 'mauvais ancien mot de passe : refusé (422), mot de passe inchangé');
    $result = $alice->request('POST', '/profil/mot-de-passe', $base + ['current_password' => '']);
    check($result['status'] === 422 && $hashOf() === $hashBefore, 'ancien mot de passe vide : refusé (422), mot de passe inchangé');
    $result = $alice->request('POST', '/profil/mot-de-passe', $base);
    check($result['status'] === 422 && $hashOf() === $hashBefore, 'ancien mot de passe absent : refusé (422), mot de passe inchangé');
    $result = $alice->request('POST', '/profil/mot-de-passe', $base + ['current_password' => $newPassword]);
    check($result['status'] === 422 && $hashOf() === $hashBefore, 'le nouveau mot de passe ne remplace pas l’ancien saisi à tort');
    $result = $alice->request('POST', '/profil/mot-de-passe', ['password_confirmation' => 'autre-mot-de-passe-56'] + $base + ['current_password' => $password]);
    check($result['status'] === 422 && $hashOf() === $hashBefore, 'confirmation différente : refusé, mot de passe inchangé');
    $result = $alice->request('POST', '/profil/mot-de-passe', $base + ['current_password' => $password, 'role' => 'administrateur']);
    check($result['status'] === 422 && $hashOf() === $hashBefore && $row($aliceId)['role'] === 'utilisateur', 'champ role falsifié avec le bon ancien mot de passe : refusé, rien n’est modifié');
    $result = $alice->request('POST', '/profil/mot-de-passe', ['_csrf' => 'invalide', 'current_password' => $password, 'new_password' => $newPassword, 'password_confirmation' => $newPassword]);
    check($result['status'] === 400 && $hashOf() === $hashBefore, 'jeton CSRF invalide : refusé (400)');
    $result = $alice->request('POST', '/profil/mot-de-passe', ['current_password' => $password, 'new_password' => 'court', 'password_confirmation' => 'court', '_csrf' => $csrf]);
    check($result['status'] === 422 && $hashOf() === $hashBefore, 'nouveau mot de passe trop court : refusé');

    $result = $alice->request('POST', '/profil/mot-de-passe', $base + ['current_password' => $password]);
    check($result['status'] === 303 && $result['location'] === '/profil', 'bon ancien mot de passe : accepté, redirection vers /profil');
    check($hashOf() !== $hashBefore && password_verify($newPassword, $hashOf()), 'le nouveau mot de passe est enregistré (haché)');
    $fresh = new Browser($baseUrl);
    $fresh->login('alice@test.example', $newPassword);
    check($row($aliceId)['role'] === 'utilisateur', 'connexion possible avec le nouveau mot de passe, rôle inchangé');

    // 4. E-mail confirmé par lien ----------------------------------------------------------
    echo "\nChangement d’e-mail\n";
    $alice = $fresh;
    $csrf = $alice->csrf('/profil');
    $result = $alice->request('POST', '/profil/email', ['_csrf' => $csrf, 'email' => 'alice.nouvelle@test.example', 'current_password' => 'mauvais-mot-de-passe']);
    check($result['status'] === 422 && $row($aliceId)['pending_email'] === null, 'POST /profil/email avec mauvais mot de passe : refusé, rien en attente');
    $result = $alice->request('POST', '/profil/email', ['_csrf' => $csrf, 'email' => 'alice.nouvelle@test.example']);
    check($result['status'] === 422 && $row($aliceId)['pending_email'] === null, 'POST /profil/email sans mot de passe : refusé, rien en attente');
    $result = $alice->request('POST', '/profil/email', ['_csrf' => $csrf, 'email' => 'bob@test.example', 'current_password' => $newPassword]);
    check($result['status'] === 422 && $row($aliceId)['email'] === 'alice@test.example', 'adresse déjà utilisée par un autre compte : refusée');

    // Le lien envoyé par ProfileService pointe vers la route du profil.
    $mailer = new class implements MailTransport {
        public array $messages = [];

        public function send(string $recipient, string $subject, string $body): bool
        {
            $this->messages[] = compact('recipient', 'subject', 'body');

            return true;
        }
    };
    $service = new ProfileService($users, $mailer, 'http://127.0.0.1:8000');
    check($service->requestEmailChange($aliceId, 'alice.nouvelle@test.example', $newPassword) === 'email_sent', 'demande d’e-mail acceptée avec le bon mot de passe');
    check(preg_match('#http://127\.0\.0\.1:8000/profil/email/confirmation\?token=([a-f0-9]{64})#', $mailer->messages[0]['body'] ?? '', $match) === 1, 'le lien envoyé par e-mail pointe vers /profil/email/confirmation');
    $token = $match[1];
    check($row($aliceId)['email'] === 'alice@test.example', 'l’adresse reste l’ancienne tant que le lien n’est pas confirmé');

    $anonymousLink = $anonymous->request('GET', '/profil/email/confirmation?token=' . $token);
    check($anonymousLink['status'] === 303 && $row($aliceId)['email'] === 'alice@test.example', 'lien ouvert sans être connecté : redirigé vers /login, rien confirmé');
    $page = $alice->request('GET', '/profil/email/confirmation?token=' . $token);
    check($page['status'] === 200 && str_contains($page['body'], 'action="/profil/email/confirmation"'), 'GET du lien connecté : page de confirmation');
    check($row($aliceId)['email'] === 'alice@test.example', 'ouvrir le lien (GET) ne confirme pas encore l’adresse');
    $result = $alice->request('POST', '/profil/email/confirmation', ['_csrf' => 'invalide', 'token' => $token]);
    check($result['status'] === 400 && $row($aliceId)['email'] === 'alice@test.example', 'confirmation sans jeton CSRF valide : refusée (400)');
    $result = $alice->request('POST', '/profil/email/confirmation', ['_csrf' => $csrf, 'token' => str_repeat('0', 64)]);
    check($result['status'] === 400 && $row($aliceId)['email'] === 'alice@test.example', 'jeton inconnu : refusé (400)');
    $result = $alice->request('POST', '/profil/email/confirmation', ['_csrf' => $csrf, 'token' => $token]);
    check($result['status'] === 200 && $row($aliceId)['email'] === 'alice.nouvelle@test.example', 'POST de confirmation : la nouvelle adresse est enregistrée');
    $result = $alice->request('POST', '/profil/email/confirmation', ['_csrf' => $csrf, 'token' => $token]);
    check($result['status'] === 400, 'le lien ne peut pas être réutilisé (400)');

    $pdo->exec("UPDATE \"user\" SET pending_email = 'expire@test.example', email_change_token_hash = '" . hash('sha256', str_repeat('a', 64))
        . "', email_change_expires_at = '2000-01-01 00:00:00' WHERE id = " . $aliceId);
    $result = $alice->request('POST', '/profil/email/confirmation', ['_csrf' => $csrf, 'token' => str_repeat('a', 64)]);
    check($result['status'] === 410 && $row($aliceId)['email'] === 'alice.nouvelle@test.example', 'lien expiré : refusé (410), adresse inchangée');

    // 5. Mot de passe imposé : seules les pages de changement restent accessibles ----------
    echo "\nMot de passe imposé par un administrateur\n";
    $pdo->exec('UPDATE "user" SET must_change_password = 1 WHERE id = ' . $aliceId);
    $result = $alice->request('GET', '/accueil');
    check($result['status'] === 303 && $result['location'] === '/profil/mot-de-passe', 'les autres pages renvoient vers /profil/mot-de-passe');
    $result = $alice->request('GET', '/profil');
    check($result['status'] === 303 && $result['location'] === '/profil/mot-de-passe', '/profil renvoie aussi vers /profil/mot-de-passe');
    check($alice->request('GET', '/profil/mot-de-passe')['status'] === 200, '/profil/mot-de-passe reste accessible');
    $forced = 'mot-de-passe-impose-78';
    $result = $alice->request('POST', '/profil/mot-de-passe', ['_csrf' => $csrf, 'current_password' => $newPassword, 'new_password' => $forced, 'password_confirmation' => $forced]);
    check($result['status'] === 303 && (int) $row($aliceId)['must_change_password'] === 0, 'changement accepté avec l’ancien mot de passe, l’obligation est levée');

    echo "\nProfil : tous les tests sont passés.\n";
} finally {
    proc_terminate($server);
    proc_close($server);
    @unlink($databaseFile);
}
