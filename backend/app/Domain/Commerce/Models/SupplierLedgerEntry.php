<?php

declare(strict_types=1);

namespace App\Domain\Commerce\Models;

use App\Domain\Ledger\Exceptions\ImmutableRecord;
use App\Domain\Tenancy\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class SupplierLedgerEntry extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'supplier_id',
        'debit',
        'credit',
        'source_type',
        'source_id',
        'entry_date',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new ImmutableRecord);
        static::deleting(fn () => throw new ImmutableRecord);
    }
}
