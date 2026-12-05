<?php

declare(strict_types=1);

namespace App\Domain\Commerce\Models;

use App\Domain\Tenancy\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string|null $barcode
 * @property string $unit
 * @property string $sell_price
 * @property string $unit_cost
 * @property string|null $reorder_level
 */
class Product extends Model
{
    use BelongsToBusiness;

    protected $fillable = ['business_id', 'name', 'barcode', 'unit', 'sell_price', 'unit_cost', 'reorder_level'];

    protected function casts(): array
    {
        return [
            'sell_price' => 'decimal:4',
            'unit_cost' => 'decimal:4',
            'reorder_level' => 'decimal:4',
        ];
    }
}
