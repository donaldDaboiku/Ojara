<?php

declare(strict_types=1);

namespace App\Domain\Commerce\Models;

use App\Domain\Tenancy\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $sale_id
 * @property int $product_id
 * @property string $quantity
 * @property string $unit_price
 * @property string $unit_cost
 * @property string $returned_quantity
 */
class SaleLine extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'sale_id',
        'product_id',
        'quantity',
        'unit_price',
        'unit_cost',
        'line_total',
        'line_cost',
        'returned_quantity',
    ];
}
