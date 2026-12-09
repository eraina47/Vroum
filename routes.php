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
$availability = new AvailabilityService($pdo);
$records = new RecordService(new RecordRepository($pdo), $availability);
$catalogController = new CatalogController($records, $availability);
$customerController = new CustomerController($records);
$productController = new ProductController($records);
$orderController = new OrderController($records);
$recordController = new RecordController($records);
$authenticated = new AuthMiddleware($userRepository);
// Seules les pages de changement de mot de passe restent accessibles quand il est imposé.
$authenticatedForPasswordChange = new AuthMiddleware($userRepository, true);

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
\Flight::group('/clients', static function () use ($customerController): void {
    \Flight::route('GET /', [$customerController, 'index']);
    \Flight::route('GET /@id:[0-9]+', [$customerController, 'show']);
}, [$authenticated, new RoleMiddleware('customers.view')]);
\Flight::group('/clients', static function () use ($recordController): void {
    \Flight::route('GET /new', static function () use ($recordController): void {
        $recordController->createForm('customers');
    });
    \Flight::route('POST /', static function () use ($recordController): void {
        $recordController->create('customers');
    });
}, [$authenticated, new RoleMiddleware('customers.create')]);
\Flight::group('/clients', static function () use ($recordController): void {
    \Flight::route('GET /@id:[0-9]+/edit', static function (string $id) use ($recordController): void {
        $recordController->editForm('customers', $id);
    });
    \Flight::route('POST /@id:[0-9]+', static function (string $id) use ($recordController): void {
        $recordController->update('customers', $id);
    });
}, [$authenticated, new RoleMiddleware('customers.modify')]);
\Flight::group('/clients', static function () use ($recordController): void {
    \Flight::route('POST /@id:[0-9]+/delete', static function (string $id) use ($recordController): void {
        $recordController->delete('customers', $id);
    });
}, [$authenticated, new RoleMiddleware('customers.delete')]);
\Flight::group('/clients', static function () use ($recordController): void {
    \Flight::route('POST /@id:[0-9]+/restore', static function (string $id) use ($recordController): void {
        $recordController->restore('customers', $id);
    });
}, [$authenticated, new RoleMiddleware('manage_trash'), new RoleMiddleware('customers.delete')]);
\Flight::group('/produits', static function () use ($productController): void {
    \Flight::route('GET /', [$productController, 'index']);
    \Flight::route('GET /@id:[0-9]+', [$productController, 'show']);
}, [$authenticated, new RoleMiddleware('products.manage')]);
\Flight::group('/produits', static function () use ($recordController): void {
    \Flight::route('GET /new', static function () use ($recordController): void {
        $recordController->createForm('products');
    });
}, [$authenticated, new RoleMiddleware('products.create')]);
\Flight::group('/produits', static function () use ($recordController): void {
    \Flight::route('POST /', static function () use ($recordController): void {
        $recordController->create('products');
    });
}, [$authenticated, new RoleMiddleware('products.create')]);
\Flight::group('/produits', static function () use ($recordController): void {
    \Flight::route('GET /@id:[0-9]+/edit', static function (string $id) use ($recordController): void {
        $recordController->editForm('products', $id);
    });
    \Flight::route('POST /@id:[0-9]+', static function (string $id) use ($recordController): void {
        $recordController->update('products', $id);
    });
}, [$authenticated, new RoleMiddleware('products.modify')]);
\Flight::group('/produits', static function () use ($recordController): void {
    \Flight::route('POST /@id:[0-9]+/delete', static function (string $id) use ($recordController): void {
        $recordController->delete('products', $id);
    });
}, [$authenticated, new RoleMiddleware('products.delete')]);
\Flight::group('/produits', static function () use ($recordController): void {
    \Flight::route('POST /@id:[0-9]+/restore', static function (string $id) use ($recordController): void {
        $recordController->restore('products', $id);
    });
}, [$authenticated, new RoleMiddleware('manage_trash'), new RoleMiddleware('products.delete')]);
\Flight::group('/voitures', static function () use ($productController): void {
    \Flight::route('GET /@id:[0-9]+', [$productController, 'vehicleDetail']);
}, [new RoleMiddleware('products.view', true, true)]);
\Flight::group('/voitures', static function () use ($productController): void {
    \Flight::route('POST /@id:[0-9]+/disponibilite', [$productController, 'setAvailability']);
}, [$authenticated, new RoleMiddleware('products.modify')]);
\Flight::group('/commandes', static function () use ($orderController): void {
    \Flight::route('GET /historique', [$orderController, 'history']);
    \Flight::route('GET /@id:[0-9]+/confirmation', [$orderController, 'confirmation']);
    \Flight::route('GET /', [$orderController, 'index']);
    \Flight::route('GET /@id:[0-9]+', [$orderController, 'show']);
}, [$authenticated, new RoleMiddleware('orders.view')]);
\Flight::group('/dashboard', static function () use ($orderController): void {
    \Flight::route('GET /', [$orderController, 'dashboard']);
}, [$authenticated, new RoleMiddleware('view_dashboard')]);
\Flight::group('/commandes', static function () use ($orderController): void {
    \Flight::route('POST /@id:[0-9]+/decision', [$orderController, 'decide']);
}, [$authenticated, new RoleMiddleware('orders.modify')]);
\Flight::group('/commandes', static function () use ($orderController): void {
    \Flight::route('POST /@id:[0-9]+/terminer', [$orderController, 'finish']);
}, [$authenticated, new RoleMiddleware('orders.modify')]);
\Flight::group('/commandes', static function () use ($recordController): void {
    \Flight::route('GET /@id:[0-9]+/edit', static function (string $id) use ($recordController): void {
        $recordController->editForm('orders', $id);
    });
    \Flight::route('POST /@id:[0-9]+', static function (string $id) use ($recordController): void {
        $recordController->update('orders', $id);
    });
}, [$authenticated, new RoleMiddleware('orders.modify')]);
\Flight::group('/commandes/nouveau', static function () use ($recordController): void {
    \Flight::route('GET /', static function () use ($recordController): void {
        $recordController->createForm('orders');
    });
}, [$authenticated, new RoleMiddleware('orders.create')]);
\Flight::group('/commandes', static function () use ($recordController): void {
    \Flight::route('POST /', static function () use ($recordController): void {
        $recordController->create('orders');
    });
}, [$authenticated, new RoleMiddleware('orders.create')]);

\Flight::group('/commandes', static function () use ($recordController): void {
    \Flight::route('POST /@id:[0-9]+/delete', static function (string $id) use ($recordController): void {
        $recordController->delete('orders', $id);
    });
}, [$authenticated, new RoleMiddleware('orders.delete')]);
\Flight::group('/commandes', static function () use ($recordController): void {
    \Flight::route('POST /@id:[0-9]+/restore', static function (string $id) use ($recordController): void {
        $recordController->restore('orders', $id);
    });
}, [$authenticated, new RoleMiddleware('manage_trash'), new RoleMiddleware('orders.delete')]);

\Flight::group('/corbeille', static function () use ($recordController): void {
    \Flight::route('GET /', [$recordController, 'trash']);
}, [$authenticated, new RoleMiddleware('manage_trash')]);
\Flight::group('/corbeille', static function () use ($recordController): void {
    \Flight::route('POST /@entity:[a-z]+/@id:[0-9]+/purge', [$recordController, 'purge']);
}, [$authenticated, new RoleMiddleware('manage_trash'), new RoleMiddleware('purge_trash')]);

\Flight::group('/profil/mot-de-passe', static function () use ($authController): void {
    \Flight::route('GET /', [$authController, 'showPasswordChange']);
    \Flight::route('POST /', [$authController, 'changePassword']);
}, [$authenticatedForPasswordChange, new RoleMiddleware('manage_profile')]);
\Flight::group('/profil', static function () use ($authController): void {
    \Flight::route('GET /', [$authController, 'account']);
    \Flight::route('POST /', [$authController, 'updateProfile']);
    \Flight::route('POST /email', [$authController, 'requestEmailChange']);
    \Flight::route('GET /email/confirmation', [$authController, 'showEmailConfirmation']);
    \Flight::route('POST /email/confirmation', [$authController, 'confirmEmailChange']);
}, [$authenticated, new RoleMiddleware('manage_profile')]);

\Flight::group('/dashboard', static function () use ($orderController): void {
    \Flight::route('GET /', [$orderController, 'dashboard']);
}, [$authenticated, new RoleMiddleware('view_dashboard')]);

\Flight::group('/logout', static function () use ($authController): void {
    \Flight::route('POST /', [$authController, 'logout']);
}, [$authenticated]);

<<<<<<< HEAD
\Flight::group('/admin/utilisateurs', static function () use ($authController): void {
    \Flight::route('GET /', [$authController, 'adminUsers']);
    \Flight::route('POST /@id:[0-9]+/role', [$authController, 'changeRole']);
    \Flight::route('POST /@id:[0-9]+/reset-password', [$authController, 'resetPassword']);
    \Flight::route('GET /@id:[0-9]+/reset-result', [$authController, 'showResetResult']);
}, [$authenticated, new RoleMiddleware('manage_accounts')]);
=======
\Flight::group('/profil', static function () use ($authController): void {
    \Flight::route('GET /', [$authController, 'account']);
    \Flight::route('POST /', [$authController, 'updateProfile']);
    \Flight::route('GET /mot-de-passe', [$authController, 'showPasswordChange']);
    \Flight::route('POST /mot-de-passe', [$authController, 'changePassword']);
    \Flight::route('POST /email', [$authController, 'requestEmailChange']);
    \Flight::route('GET /email/confirmation', [$authController, 'showEmailConfirmation']);
    \Flight::route('POST /email/confirmation', [$authController, 'confirmEmailChange']);
}, [$authenticated, new RoleMiddleware('manage_profile')]);

>>>>>>> 6585b8a783a51169fc6947716e6d00ff19d397bb
\Flight::group('/admin/password-reset-requests', static function () use ($authController): void {
    \Flight::route('GET /', [$authController, 'adminPasswordResetRequests']);
    \Flight::route('POST /@id:[0-9]+/approve', [$authController, 'approvePasswordResetRequest']);
}, [$authenticated, new RoleMiddleware('manage_accounts')]);
