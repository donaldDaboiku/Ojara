<?php

declare(strict_types=1);

namespace App\Domain\Commerce\Models;

use App\Domain\Tenancy\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $goods_total
 * @property string $transport
 * @property string $paid
 * @property int|null $journal_entry_id
 */
class Purchase extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'branch_id',
        'supplier_id',
        'entry_date',
        'goods_total',
        'transport',
        'paid',
        'tender',
        'journal_entry_id',
    ];

    protected function casts(): array
    {
        return [
            'goods_total' => 'decimal:4',
            'transport' => 'decimal:4',
            'paid' => 'decimal:4',
            'entry_date' => 'date',
        ];
    }
}
