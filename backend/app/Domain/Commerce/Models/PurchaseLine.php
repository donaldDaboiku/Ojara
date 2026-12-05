<?php

declare(strict_types=1);

namespace App\Domain\Commerce\Models;

use App\Domain\Tenancy\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

class PurchaseLine extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'purchase_id',
        'product_id',
        'quantity',
        'unit_cost',
        'line_total',
        'allocated_transport',
    ];
}
