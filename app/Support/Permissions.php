<?php

declare(strict_types=1);

namespace Vroum\Support;

final class Permissions
{
    private const MATRIX = [
        'visiteur' => [
            'customers.view' => false, 'customers.create' => false, 'customers.modify' => false, 'customers.delete' => false,
            'products.view' => true, 'products.manage' => false, 'products.create' => false, 'products.modify' => false, 'products.delete' => false,
            'orders.view' => false, 'orders.create' => false, 'orders.modify' => false, 'orders.delete' => false,
            'manage_accounts' => false, 'view_dashboard' => false, 'manage_profile' => false, 'manage_trash' => false, 'purge_trash' => false,
        ],
        'utilisateur' => [
            'customers.view' => true, 'customers.create' => true, 'customers.modify' => true, 'customers.delete' => true,
            'products.view' => true, 'products.manage' => false, 'products.create' => false, 'products.modify' => false, 'products.delete' => false,
            'orders.view' => true, 'orders.create' => true, 'orders.modify' => true, 'orders.delete' => true,
            'manage_accounts' => false, 'view_dashboard' => false, 'manage_profile' => true, 'manage_trash' => true, 'purge_trash' => false,
        ],
        'gestionnaire' => [
            'customers.view' => true, 'customers.create' => true, 'customers.modify' => true, 'customers.delete' => true,
            'products.view' => true, 'products.manage' => true, 'products.create' => true, 'products.modify' => true, 'products.delete' => true,
            'orders.view' => true, 'orders.create' => true, 'orders.modify' => true, 'orders.delete' => true,
            'manage_accounts' => false, 'view_dashboard' => true, 'manage_profile' => true, 'manage_trash' => true, 'purge_trash' => false,
        ],
        'administrateur' => [
            'customers.view' => true, 'customers.create' => true, 'customers.modify' => true, 'customers.delete' => true,
            'products.view' => true, 'products.manage' => true, 'products.create' => true, 'products.modify' => true, 'products.delete' => true,
            'orders.view' => true, 'orders.create' => true, 'orders.modify' => true, 'orders.delete' => true,
            'manage_accounts' => true, 'view_dashboard' => true, 'manage_profile' => true, 'manage_trash' => true, 'purge_trash' => true,
        ],
    ];

    public static function allows(?string $role, string $permission): bool
    {
        return $role !== null && (self::MATRIX[$role][$permission] ?? false);
    }

    public static function matrix(): array
    {
        return self::MATRIX;
    }

    public static function canAccessAllRecords(?string $role): bool
    {
        return in_array($role, ['gestionnaire', 'administrateur'], true);
    }
}
