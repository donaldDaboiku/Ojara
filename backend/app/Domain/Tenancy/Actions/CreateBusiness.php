<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Audit\Audit;
use App\Domain\Ledger\Models\Account;
use App\Domain\Tenancy\BusinessContext;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Business;
use App\Domain\Tenancy\Models\BusinessSetting;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Roles;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateBusiness
{
    public function __construct(private readonly Roles $roles) {}

    public function handle(User $user, string $name, string $type): Business
    {
        if (! in_array($type, ['retail', 'service', 'job', 'hybrid'], true)) {
            throw new ApiException('invalid_business_type', 'Choose retail, service, job, or hybrid.', 422);
        }

        return DB::transaction(function () use ($user, $name, $type): Business {
            $business = Business::query()->create(['name' => $name, 'type' => $type]);
            Membership::query()->create(['business_id' => $business->id, 'user_id' => $user->id]);
            app(BusinessContext::class)->set($business->id);

            Branch::query()->create([
                'business_id' => $business->id,
                'name' => 'Main',
                'is_default' => true,
            ]);

            BusinessSetting::query()->create([
                'business_id' => $business->id,
                'currency' => 'NGN',
                'timezone' => 'Africa/Lagos',
                'business_day_cutoff' => '00:00:00',
                'allow_negative_stock' => true,
                'vat_enabled' => false,
            ]);

            foreach (config('chart.accounts') as $account) {
                Account::query()->create([
                    'business_id' => $business->id,
                    'code' => $account['code'],
                    'name' => $account['name'],
                    'type' => $account['type'],
                ]);
            }

            $this->roles->grant($user, $business->id, 'Owner');
            Audit::record('business_created', $business, [], $user->id);

            return $business->load(['branches', 'accounts']);
        });
    }
}
