<?php

declare(strict_types=1);

use Vroum\Support\Permissions;

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

$expected = [
    'visiteur' => ['products.view' => true, 'customers.view' => false, 'orders.create' => false, 'manage_accounts' => false],
    'utilisateur' => ['customers.view' => true, 'orders.create' => true, 'manage_accounts' => false],
    'gestionnaire' => ['customers.delete' => true, 'orders.modify' => true, 'manage_accounts' => false],
    'administrateur' => ['customers.delete' => true, 'orders.modify' => true, 'manage_accounts' => true],
];
foreach ($expected as $role => $permissions) {
    foreach ($permissions as $permission => $allowed) {
        if (Permissions::allows($role, $permission) !== $allowed) {
            throw new RuntimeException('Unexpected permission result for ' . $role . '/' . $permission);
        }
    }
}
if (Permissions::allows(null, 'customers.view')) {
    throw new RuntimeException('Anonymous users must not access customer records.');
}
echo "Matrice des permissions validée.\n";
