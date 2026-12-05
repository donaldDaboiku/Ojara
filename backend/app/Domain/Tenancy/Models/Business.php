<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Domain\Ledger\Models\Account;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $type
 */
class Business extends Model
{
    protected $fillable = ['name', 'type'];

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function settings(): HasMany
    {
        return $this->hasMany(BusinessSetting::class);
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }
}
