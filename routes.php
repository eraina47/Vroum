<?php

declare(strict_types=1);

use Vroum\Controllers\AuthController;
use Vroum\Controllers\CatalogController;
use Vroum\Controllers\ProductController;
use Vroum\Middleware\AuthMiddleware;
use Vroum\Middleware\RoleMiddleware;
use Vroum\Repositories\RecordRepository;
use Vroum\Services\AdminPasswordResetRequestService;
use Vroum\Services\AvailabilityService;
use Vroum\Services\LoginRateLimiter;
use Vroum\Services\PasswordResetService;
use Vroum\Services\PhpMailTransport;
use Vroum\Services\ProfileService;
use Vroum\Services\RecordService;
use Vroum\Support\HttpErrorResponder;

$mailTransport = new PhpMailTransport();
$baseUrl = (string) (getenv('VROUM_BASE_URL') ?: '');
$profileService = new ProfileService($userRepository, $mailTransport, $baseUrl);
$rateLimiter = new LoginRateLimiter($pdo);
$passwordResetService = new PasswordResetService(
    $userRepository,
    $rateLimiter,
    $mailTransport,
    $baseUrl
);
$resetRequests = new AdminPasswordResetRequestService(
    $pdo,
    $userRepository,
    $rateLimiter,
    $passwordResetService
);
$authController = new AuthController(
    $authService,
    $userRepository,
    $profileService,
    $passwordResetService,
    $resetRequests
);
$records = new RecordService(new RecordRepository($pdo));
$catalogController = new CatalogController($records, new AvailabilityService($pdo));
$productController = new ProductController($records);
$authenticated = new AuthMiddleware($userRepository);

\Flight::map('notFound', static function (): void {
    HttpErrorResponder::notFound();
});
\Flight::map('error', static function (\Throwable $exception): void {
    HttpErrorResponder::serverError($exception);
});

\Flight::route('GET /', [$authController, 'showLogin']);
\Flight::route('GET /login', [$authController, 'showLogin']);
\Flight::route('POST /login', [$authController, 'login']);
\Flight::route('GET /register', [$authController, 'showRegister']);
\Flight::route('POST /register', [$authController, 'register']);
\Flight::route('GET /forgot-password', [$authController, 'showForgotPassword']);
\Flight::route('POST /forgot-password', [$authController, 'requestPasswordReset']);
\Flight::route('GET /reset-password/@token', [$authController, 'showPasswordReset']);
\Flight::route('POST /reset-password/@token', [$authController, 'resetPasswordByToken']);

\Flight::route('GET /visiter', [$catalogController, 'index']);
\Flight::route('GET /catalogue', [$catalogController, 'index']);
\Flight::group('/accueil', static function () use ($catalogController): void {
    \Flight::route('GET /recherche', [$catalogController, 'search']);
    \Flight::route('GET /', [$catalogController, 'home']);
}, [$authenticated]);
\Flight::group('/produits', static function () use ($productController): void {
    \Flight::route('GET /', [$productController, 'index']);
    \Flight::route('GET /@id:[0-9]+', [$productController, 'show']);
}, [new RoleMiddleware('products.view', true, true)]);

\Flight::group('/logout', static function () use ($authController): void {
    \Flight::route('POST /', [$authController, 'logout']);
}, [$authenticated]);

\Flight::group('/admin/password-reset-requests', static function () use ($authController): void {
    \Flight::route('GET /', [$authController, 'adminPasswordResetRequests']);
    \Flight::route('POST /@id:[0-9]+/approve', [$authController, 'approvePasswordResetRequest']);
}, [$authenticated, new RoleMiddleware('manage_accounts')]);
