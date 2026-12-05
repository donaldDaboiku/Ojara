<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Models;

use App\Domain\Ledger\Exceptions\ImmutableRecord;
use App\Domain\Tenancy\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $account_id
 * @property string $debit
 * @property string $credit
 */
class JournalLine extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'journal_entry_id',
        'account_id',
        'branch_id',
        'debit',
        'credit',
        'party_type',
        'party_id',
    ];

    protected function casts(): array
    {
        return [
            'debit' => 'decimal:4',
            'credit' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new ImmutableRecord);
        static::deleting(fn () => throw new ImmutableRecord);
    }
}
