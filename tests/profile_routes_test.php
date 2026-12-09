<?php

declare(strict_types=1);

use Vroum\Repositories\UserRepository;

$root = dirname(__DIR__);
require $root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
require $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'cli_bootstrap.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('ÉCHEC : ' . $message);
    }
    echo '  ok - ' . $message . "\n";
}

final class Browser
{
    /** @var array<string, string> */
    private array $cookies = [];

    public function __construct(private readonly string $baseUrl)
    {
    }

    /** @return array{status: int, location: ?string, body: string} */
    public function request(string $method, string $path, array $data = []): array
    {
        $headers = ['Accept: text/html'];
        if ($this->cookies !== []) {
            $pairs = [];
            foreach ($this->cookies as $name => $value) {
                $pairs[] = $name . '=' . $value;
            }
            $headers[] = 'Cookie: ' . implode('; ', $pairs);
        }
        $options = [
            'method' => $method,
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 15,
        ];
        if ($method === 'POST') {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $options['content'] = http_build_query($data);
        }
        $options['header'] = implode("\r\n", $headers);

        $body = @file_get_contents($this->baseUrl . $path, false, stream_context_create(['http' => $options]));
        $responseHeaders = $http_response_header ?? [];
        if ($body === false || $responseHeaders === []) {
            throw new RuntimeException('Le serveur ne répond pas pour ' . $method . ' ' . $path);
        }

        $status = 0;
        $location = null;
        foreach ($responseHeaders as $line) {
            if (preg_match('#^HTTP/\S+ (\d{3})#', $line, $match) === 1) {
                $status = (int) $match[1];
            } elseif (stripos($line, 'Location:') === 0) {
                $location = trim(substr($line, 9));
            } elseif (stripos($line, 'Set-Cookie:') === 0) {
                $cookie = trim(substr($line, 11));
                [$pair] = explode(';', $cookie, 2);
                [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
                if ($value === '' || $value === 'deleted') {
                    unset($this->cookies[$name]);
                } else {
                    $this->cookies[$name] = $value;
                }
            }
        }

        return ['status' => $status, 'location' => $location, 'body' => $body];
    }

    public function csrf(string $path): string
    {
        $page = $this->request('GET', $path);
        if (preg_match('/name="_csrf" value="([^"]+)"/', $page['body'], $match) !== 1) {
            throw new RuntimeException('Jeton CSRF introuvable sur ' . $path);
        }

        return html_entity_decode($match[1]);
    }

    public function login(string $email, string $password): void
    {
        $token = $this->csrf('/login');
        $result = $this->request('POST', '/login', ['_csrf' => $token, 'email' => $email, 'password' => $password]);
        if ($result['status'] !== 303 || $result['location'] !== '/accueil') {
            throw new RuntimeException('Connexion impossible pour ' . $email . ' (HTTP ' . $result['status'] . ').');
        }
    }
}

$databaseFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_profile_routes_' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('VROUM_DB_PATH=' . $databaseFile);
$pdo = connect_database();
$users = new UserRepository($pdo);
$password = 'old-valid-password-123';
foreach ([
    'profile-user@test.example' => ['Profil Test', 'utilisateur'],
    'profile-visitor@test.example' => ['Visiteur Test', 'visiteur'],
] as $email => [$name, $role]) {
    if (!$users->create($name, $email, password_hash($password, PASSWORD_DEFAULT))) {
        throw new RuntimeException('Impossible de créer le compte de test ' . $email);
    }
    $account = $users->findByEmail($email);
    if ($account === null || !$users->updateRole((int) $account['id'], $role)) {
        throw new RuntimeException('Impossible de définir le rôle du compte ' . $email);
    }
}
$account = $users->findByEmail('profile-user@test.example');
if ($account === null) {
    throw new RuntimeException('Compte utilisateur de test introuvable.');
}
$userId = (int) $account['id'];

$probe = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
if ($probe === false) {
    throw new RuntimeException('Aucun port libre : ' . $errorMessage);
}
$socketName = (string) stream_socket_get_name($probe, false);
$port = (int) substr($socketName, strrpos($socketName, ':') + 1);
fclose($probe);
$logFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_profile_routes_' . bin2hex(random_bytes(4)) . '.log';
$server = proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $root . DIRECTORY_SEPARATOR . 'public', $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'index.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']],
    $pipes,
    $root,
    array_merge(getenv(), ['VROUM_DB_PATH' => $databaseFile, 'SESSION_SECURE_COOKIE' => '0'])
);
if (!is_resource($server)) {
    throw new RuntimeException('Impossible de démarrer le serveur PHP.');
}

$exitCode = 0;
try {
    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if ($socket !== false) {
            fclose($socket);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    check($ready, 'le serveur PHP de test démarre');
    $baseUrl = 'http://127.0.0.1:' . $port;
    $anonymous = new Browser($baseUrl);
    $response = $anonymous->request('GET', '/profil');
    check($response['status'] === 303 && $response['location'] === '/login', 'un visiteur non connecté est redirigé vers la connexion');

    $visitor = new Browser($baseUrl);
    $visitor->login('profile-visitor@test.example', $password);
    $response = $visitor->request('GET', '/profil');
    check($response['status'] === 403, 'le rôle visiteur sans manage_profile reçoit 403');
    check(!str_contains($visitor->request('GET', '/catalogue')['body'], 'href="/profil"'), 'le lien Mon profil est masqué sans permission');

    $browser = new Browser($baseUrl);
    $browser->login('profile-user@test.example', $password);
    $profilePage = $browser->request('GET', '/profil');
    check($profilePage['status'] === 200 && str_contains($profilePage['body'], 'href="/profil">Mon profil</a>'), 'GET /profil et le lien de menu fonctionnent');

    $token = $browser->csrf('/profil');
    $response = $browser->request('POST', '/profil', [
        '_csrf' => $token,
        'display_name' => 'Tentative de changement',
        'locale' => 'fr',
        'role' => 'administrateur',
    ]);
    $updatedAccount = $users->findById($userId);
    check($response['status'] === 422, 'POST /profil refuse un champ role falsifié');
    check($updatedAccount !== null && $updatedAccount['role'] === 'utilisateur', 'la tentative ne modifie pas le rôle stocké');

    $response = $browser->request('GET', '/profil/mot-de-passe');
    check($response['status'] === 200, 'GET /profil/mot-de-passe fonctionne');
    $token = $browser->csrf('/profil/mot-de-passe');
    $response = $browser->request('POST', '/profil/mot-de-passe', [
        '_csrf' => $token,
        'current_password' => 'wrong-current-password',
        'new_password' => 'new-valid-password-456',
        'password_confirmation' => 'new-valid-password-456',
    ]);
    $passwordQuery = $pdo->prepare('SELECT password_hash FROM "user" WHERE id = :id');
    $passwordQuery->execute([':id' => $userId]);
    $passwordHash = $passwordQuery->fetchColumn();
    check($response['status'] === 422, 'POST /profil/mot-de-passe refuse un ancien mot de passe incorrect');
    check(
        is_string($passwordHash)
        && password_verify($password, $passwordHash)
        && !password_verify('new-valid-password-456', $passwordHash),
        'un ancien mot de passe incorrect ne change pas le mot de passe'
    );
    $response = $browser->request('POST', '/profil/mot-de-passe', [
        '_csrf' => $browser->csrf('/profil/mot-de-passe'),
        'current_password' => $password,
        'new_password' => 'new-valid-password-456',
        'password_confirmation' => 'new-valid-password-456',
        'role' => 'administrateur',
    ]);
    $updatedAccount = $users->findById($userId);
    check($response['status'] === 422, 'POST /profil/mot-de-passe refuse aussi le champ role');
    check($updatedAccount !== null && $updatedAccount['role'] === 'utilisateur', 'un champ role ne modifie pas le rôle depuis une autre action');

    $response = $browser->request('POST', '/profil/email', [
        '_csrf' => $browser->csrf('/profil'),
        'email' => 'new-profile-email@test.example',
        'current_password' => 'wrong-current-password',
    ]);
    check($response['status'] === 422, 'POST /profil/email exige le mot de passe actuel');

    $confirmationPath = '/profil/email/confirmation?token=' . str_repeat('a', 64);
    $response = $browser->request('GET', $confirmationPath);
    check($response['status'] === 200 && str_contains($response['body'], 'action="/profil/email/confirmation"'), 'GET /profil/email/confirmation affiche le formulaire du lien');
    $response = $browser->request('POST', '/profil/email/confirmation', [
        '_csrf' => $browser->csrf($confirmationPath),
        'token' => str_repeat('a', 64),
        'role' => 'administrateur',
    ]);
    check($response['status'] === 422, 'POST /profil/email/confirmation refuse les champs qui ne sont pas un jeton');
    $response = $browser->request('POST', '/profil/email/confirmation', [
        '_csrf' => $browser->csrf($confirmationPath),
        'token' => str_repeat('a', 64),
    ]);
    check($response['status'] === 400, 'POST /profil/email/confirmation refuse un jeton inconnu');
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    $exitCode = 1;
} finally {
    proc_terminate($server);
    proc_close($server);
    foreach ([$databaseFile, $databaseFile . '-wal', $databaseFile . '-shm', $logFile] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
}

exit($exitCode);
