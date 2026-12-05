<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use App\Domain\Ledger\Exceptions\ImmutableRecord;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new ImmutableRecord);
        static::deleting(fn () => throw new ImmutableRecord);
    }
}
