<?php

declare(strict_types=1);

namespace App\Domain\Commerce\Models;

use App\Domain\Tenancy\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $sell_total
 * @property string $cost_total
 */
class SaleReturn extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'branch_id',
        'sale_id',
        'product_id',
        'entry_date',
        'quantity',
        'sell_total',
        'cost_total',
        'tender',
        'journal_entry_id',
    ];
}
