<?php

declare(strict_types=1);

namespace App\Domain\Commerce\Models;

use App\Domain\Tenancy\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $capital
 */
class OpeningBalance extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'branch_id',
        'entry_date',
        'cash',
        'inventory',
        'receivables',
        'capital',
        'journal_entry_id',
    ];

    protected function casts(): array
    {
        return [
            'cash' => 'decimal:4',
            'inventory' => 'decimal:4',
            'receivables' => 'decimal:4',
            'capital' => 'decimal:4',
            'entry_date' => 'date',
        ];
    }
}
