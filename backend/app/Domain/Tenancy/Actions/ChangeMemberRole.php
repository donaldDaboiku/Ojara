<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Audit\Audit;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Roles;
use App\Exceptions\ApiException;
use App\Models\User;

class ChangeMemberRole
{
    public function __construct(private readonly Roles $roles) {}

    public function add(int $businessId, string $phone, string $role): Membership
    {
        $user = User::query()->where('phone', $phone)->first();
        if (! $user) {
            throw new ApiException('member_not_found', 'No account uses that phone number.', 422);
        }

        $existing = Membership::query()->where('business_id', $businessId)->where('user_id', $user->id)->first();
        if ($existing) {
            throw new ApiException('already_member', 'That person is already in this business.', 422);
        }

        $membership = Membership::query()->create(['business_id' => $businessId, 'user_id' => $user->id]);
        $this->roles->grant($user, $businessId, $role);
        Audit::record('role_changed', $membership, ['role' => $role]);

        return $membership->load('user');
    }

    public function change(Membership $membership, string $role): Membership
    {
        $user = $membership->user;
        if (! $user instanceof User) {
            throw new ApiException('member_not_found', 'No account uses that phone number.', 422);
        }

        $this->roles->grant($user, (int) $membership->business_id, $role);
        Audit::record('role_changed', $membership, ['role' => $role]);

        return $membership->load('user');
    }
}
