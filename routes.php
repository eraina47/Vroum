<?php

declare(strict_types=1);

use Vroum\Controllers\AuthController;
use Vroum\Controllers\CatalogController;
use Vroum\Controllers\CustomerController;
use Vroum\Controllers\OrderController;
use Vroum\Controllers\ProductController;
use Vroum\Controllers\RecordController;
use Vroum\Middleware\AuthMiddleware;
use Vroum\Middleware\RoleMiddleware;
use Vroum\Repositories\RecordRepository;
use Vroum\Support\HttpErrorResponder;
use Vroum\Services\RecordService;
use Vroum\Services\LoginRateLimiter;
use Vroum\Services\PhpMailTransport;
use Vroum\Services\PasswordResetService;
use Vroum\Services\ProfileService;

$mailTransport = new PhpMailTransport();
$baseUrl = (string) (getenv('VROUM_BASE_URL') ?: '');
$profileService = new ProfileService(
    $userRepository,
    $mailTransport,
    $baseUrl
);
$passwordResetService = new PasswordResetService(
    $userRepository,
    new LoginRateLimiter($pdo),
    $mailTransport,
    $baseUrl
);
$authController = new AuthController($authService, $userRepository, $profileService, $passwordResetService);
$records = new RecordService(new RecordRepository($pdo));
$catalogController = new CatalogController();
$customerController = new CustomerController($records);
$orderController = new OrderController($records);
$productController = new ProductController($records);
$recordController = new RecordController($records);
$authenticated = new AuthMiddleware($userRepository);
$passwordChangeAllowed = new AuthMiddleware($userRepository, true);

\Flight::map('notFound', static function (): void {
    HttpErrorResponder::notFound();
});
\Flight::map('error', static function (\Throwable $exception): void {
    HttpErrorResponder::serverError($exception);
});

\Flight::group('', static function () use ($authController, $catalogController): void {
    \Flight::route('GET /', static function (): void {
        header('Location: /produits', true, 303);
        exit;
    });
    \Flight::route('GET /catalogue', [$catalogController, 'index']);
    \Flight::route('GET /register', [$authController, 'showRegister']);
    \Flight::route('POST /register', [$authController, 'register']);
    \Flight::route('GET /login', [$authController, 'showLogin']);
    \Flight::route('POST /login', [$authController, 'login']);
    \Flight::route('GET /forgot-password', [$authController, 'showForgotPassword']);
    \Flight::route('POST /forgot-password', [$authController, 'requestPasswordReset']);
    \Flight::route('GET /reset-password/@token', [$authController, 'showPasswordReset']);
    \Flight::route('POST /reset-password/@token', [$authController, 'resetPasswordByToken']);
});

\Flight::group('/produits', static function () use ($productController): void {
    \Flight::route('GET /', [$productController, 'index']);
    \Flight::route('GET /@id:[0-9]+', [$productController, 'show']);
}, [new RoleMiddleware('products.view', true, true)]);

\Flight::group('/clients', static function () use ($customerController): void {
    \Flight::route('GET /', [$customerController, 'index']);
    \Flight::route('GET /@id:[0-9]+', [$customerController, 'show']);
}, [$authenticated, new RoleMiddleware('customers.view')]);

\Flight::group('/commandes', static function () use ($orderController): void {
    \Flight::route('GET /', [$orderController, 'index']);
    \Flight::route('GET /@id:[0-9]+', [$orderController, 'show']);
}, [$authenticated, new RoleMiddleware('orders.view')]);

\Flight::group('/dashboard', static function () use ($orderController): void {
    \Flight::route('GET /', [$orderController, 'dashboard']);
}, [$authenticated, new RoleMiddleware('view_dashboard')]);

\Flight::group('/logout', static function () use ($authController): void {
    \Flight::route('POST /', [$authController, 'logout']);
}, [$passwordChangeAllowed]);

\Flight::group('/account', static function () use ($authController): void {
    \Flight::route('GET /', [$authController, 'account']);
    \Flight::route('POST /profile', [$authController, 'updateProfile']);
    \Flight::route('POST /email', [$authController, 'requestEmailChange']);
}, [$authenticated, new RoleMiddleware('manage_profile')]);
\Flight::route('GET /account/confirm-email', [$authController, 'showEmailConfirmation']);
\Flight::route('POST /account/confirm-email', [$authController, 'confirmEmailChange']);

\Flight::group('/password', static function () use ($authController): void {
    \Flight::route('GET /change', [$authController, 'showPasswordChange']);
    \Flight::route('POST /change', [$authController, 'changePassword']);
}, [$passwordChangeAllowed, new RoleMiddleware('manage_profile', true)]);

\Flight::group('/admin/users', static function () use ($authController): void {
    \Flight::route('GET /', [$authController, 'adminUsers']);
    \Flight::route('POST /@id:[0-9]+/role', [$authController, 'changeRole']);
    \Flight::route('POST /@id:[0-9]+/reset-password', [$authController, 'resetPassword']);
    \Flight::route('GET /@id:[0-9]+/reset-result', [$authController, 'showResetResult']);
}, [$authenticated, new RoleMiddleware('manage_accounts')]);

foreach ([
    ['customers', '/clients', 'customers'],
    ['products', '/produits', 'products'],
    ['orders', '/commandes', 'orders'],
] as [$entity, $prefix, $permission]) {
    \Flight::group($prefix, static function () use ($recordController, $entity): void {
        \Flight::route('GET /new', static function () use ($recordController, $entity): void {
            $recordController->createForm($entity);
        });
        \Flight::route('POST /', static function () use ($recordController, $entity): void {
            $recordController->create($entity);
        });
    }, [$authenticated, new RoleMiddleware($permission . '.create')]);

    \Flight::group($prefix, static function () use ($recordController, $entity): void {
        \Flight::route('GET /@id:[0-9]+/edit', static function (string $id) use ($recordController, $entity): void {
            $recordController->editForm($entity, $id);
        });
        \Flight::route('POST /@id:[0-9]+', static function (string $id) use ($recordController, $entity): void {
            $recordController->update($entity, $id);
        });
    }, [$authenticated, new RoleMiddleware($permission . '.modify')]);

    \Flight::group($prefix, static function () use ($recordController, $entity): void {
        \Flight::route('POST /@id:[0-9]+/delete', static function (string $id) use ($recordController, $entity): void {
            $recordController->delete($entity, $id);
        });
    }, [$authenticated, new RoleMiddleware($permission . '.delete')]);

    \Flight::group($prefix, static function () use ($recordController, $entity): void {
        \Flight::route('POST /@id:[0-9]+/restore', static function (string $id) use ($recordController, $entity): void {
            $recordController->restore($entity, $id);
        });
    }, [$authenticated, new RoleMiddleware('manage_trash')]);
}

\Flight::group('/corbeille', static function () use ($recordController): void {
    \Flight::route('GET /', [$recordController, 'trash']);
}, [$authenticated, new RoleMiddleware('manage_trash')]);
