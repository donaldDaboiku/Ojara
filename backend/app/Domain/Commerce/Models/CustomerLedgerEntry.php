<?php

declare(strict_types=1);

namespace App\Domain\Commerce\Models;

use App\Domain\Ledger\Exceptions\ImmutableRecord;
use App\Domain\Tenancy\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class CustomerLedgerEntry extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'customer_id',
        'debit',
        'credit',
        'source_type',
        'source_id',
        'entry_date',
    ];

    protected function casts(): array
    {
        return [
            'debit' => 'decimal:4',
            'credit' => 'decimal:4',
            'entry_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new ImmutableRecord);
        static::deleting(fn () => throw new ImmutableRecord);
    }
}
