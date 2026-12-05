<?php

declare(strict_types=1);

namespace App\Domain\Commerce\Models;

use App\Domain\Tenancy\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $product_id
 * @property string $quantity
 * @property string $average_cost
 * @property bool $is_negative
 */
class StockBalance extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'branch_id',
        'product_id',
        'quantity',
        'average_cost',
        'is_negative',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'average_cost' => 'decimal:4',
            'is_negative' => 'boolean',
        ];
    }
}
