<?php

declare(strict_types=1);

namespace App\Domain\Commerce\Models;

use App\Domain\Tenancy\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $total
 * @property string $cost_total
 * @property string $paid
 * @property int $branch_id
 * @property int|null $customer_id
 * @property int|null $journal_entry_id
 * @property Carbon $entry_date
 */
class Sale extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'branch_id',
        'customer_id',
        'entry_date',
        'total',
        'cost_total',
        'paid',
        'tender',
        'journal_entry_id',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:4',
            'cost_total' => 'decimal:4',
            'paid' => 'decimal:4',
            'entry_date' => 'date',
        ];
    }

    /** @return HasMany<SaleLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SaleLine::class);
    }
}
