<?php

declare(strict_types=1);

use Vroum\Repositories\UserRepository;
use Vroum\Services\AuthService;
use Vroum\Services\LoginRateLimiter;
use Vroum\Support\Session;

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'cli_bootstrap.php';

load_project_environment();
Session::start();

$pdo = open_database_connection();
$userRepository = new UserRepository($pdo);
$authService = new AuthService($userRepository, new LoginRateLimiter($pdo));

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'routes.php';

\Flight::start();
