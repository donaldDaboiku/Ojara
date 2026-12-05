<?php

declare(strict_types=1);

namespace App\Domain\Commerce\Models;

use App\Domain\Tenancy\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $amount
 * @property string $applied
 * @property string $deposit
 */
class CustomerPayment extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'branch_id',
        'customer_id',
        'entry_date',
        'amount',
        'applied',
        'deposit',
        'tender',
        'journal_entry_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'applied' => 'decimal:4',
            'deposit' => 'decimal:4',
            'entry_date' => 'date',
        ];
    }
}
