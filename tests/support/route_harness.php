<?php

declare(strict_types=1);

/*
 * Harnais commun aux tests de routes : vérification, « navigateur » avec cookies et démarrage
 * du vrai serveur PHP sur une base SQLite temporaire (VROUM_DB_PATH).
 */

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
        $options = ['method' => $method, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 15];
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
                [$pair] = explode(';', trim(substr($line, 11)), 2);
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
            throw new RuntimeException('Jeton CSRF introuvable sur ' . $path . ' (HTTP ' . $page['status'] . ').');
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

/**
 * Démarre le serveur PHP intégré. Retourne [processus, URL de base].
 *
 * @return array{0: resource, 1: string}
 */
function start_test_server(string $root, string $databaseFile): array
{
    $probe = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
    if ($probe === false) {
        throw new RuntimeException('Aucun port libre : ' . $errorMessage);
    }
    $name = (string) stream_socket_get_name($probe, false);
    $port = (int) substr($name, strrpos($name, ':') + 1);
    fclose($probe);

    $public = $root . DIRECTORY_SEPARATOR . 'public';
    $log = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vroum_test_server.log';
    $server = proc_open(
        [PHP_BINARY, '-d', 'session.save_path=' . sys_get_temp_dir(), '-S', '127.0.0.1:' . $port, '-t', $public, $public . DIRECTORY_SEPARATOR . 'index.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
        $pipes,
        $root,
        array_merge(getenv(), ['VROUM_DB_PATH' => $databaseFile, 'SESSION_SECURE_COOKIE' => '0'])
    );
    if (!is_resource($server)) {
        throw new RuntimeException('Impossible de démarrer le serveur PHP.');
    }
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if ($socket !== false) {
            fclose($socket);

            return [$server, 'http://127.0.0.1:' . $port];
        }
        usleep(100000);
    }
    proc_terminate($server);
    throw new RuntimeException('Le serveur PHP de test ne répond pas.');
}
