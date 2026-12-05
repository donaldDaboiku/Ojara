<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Models;

use App\Domain\Ledger\Exceptions\ImmutableRecord;
use App\Domain\Tenancy\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $business_id
 * @property int $branch_id
 * @property Carbon $entry_date
 * @property Carbon $business_date
 * @property int|null $reverses_entry_id
 */
class JournalEntry extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'branch_id',
        'entry_date',
        'business_date',
        'source_type',
        'source_id',
        'posted_by',
        'reverses_entry_id',
        'memo',
    ];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'business_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new ImmutableRecord);
        static::deleting(fn () => throw new ImmutableRecord);
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }
}
