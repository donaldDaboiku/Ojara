<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Exceptions\ApiException;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class Roles
{
    public const PERMISSIONS = [
        'business.update',
        'settings.update',
        'members.manage',
        'journal.post',
        'trial-balance.view',
        'audit.view',
        'products.manage',
        'customers.manage',
        'sales.post',
        'payments.post',
        'expenses.post',
        'books.view',
        'opening.post',
        'suppliers.manage',
        'purchases.post',
        'stock.adjust',
        'returns.post',
        'assistant.use',
    ];

    public const NAMES = [
        'Owner',
        'Administrator',
        'Manager',
        'Cashier',
        'Storekeeper',
        'Accountant',
    ];

    /**
     * @return array<string, list<string>>
     */
    public static function matrix(): array
    {
        return [
            'Owner' => self::PERMISSIONS,
            'Administrator' => self::PERMISSIONS,
            'Manager' => ['products.manage', 'customers.manage', 'sales.post', 'payments.post', 'expenses.post', 'books.view', 'suppliers.manage', 'purchases.post', 'stock.adjust', 'returns.post', 'assistant.use'],
            'Cashier' => ['customers.manage', 'sales.post', 'payments.post', 'returns.post'],
            'Storekeeper' => ['products.manage', 'suppliers.manage', 'purchases.post', 'stock.adjust'],
            'Accountant' => ['trial-balance.view', 'audit.view', 'expenses.post', 'books.view', 'opening.post', 'assistant.use'],
        ];
    }

    public function grant(User $user, int $businessId, string $role): void
    {
        if (! in_array($role, self::NAMES, true)) {
            throw new ApiException('invalid_role', 'That role is not available.', 422);
        }

        $this->prepare($businessId);
        $currentName = $user->getRoleNames()->first();

        if ($currentName === 'Owner' && $role !== 'Owner' && User::role('Owner')->count() <= 1) {
            throw new ApiException('last_owner', 'The business needs an owner.', 422);
        }

        $user->syncRoles([$role]);
    }

    public function nameFor(User $user, int $businessId): ?string
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($businessId);
        setPermissionsTeamId($businessId);
        $name = $user->getRoleNames()->first();

        return is_string($name) ? $name : null;
    }

    private function prepare(int $businessId): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($businessId);
        setPermissionsTeamId($businessId);

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (self::matrix() as $name => $permissions) {
            $role = Role::findOrCreate($name, 'web');
            $role->syncPermissions($permissions);
        }
    }
}
