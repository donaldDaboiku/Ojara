<?php

declare(strict_types=1);

namespace App\Domain\Commerce\Models;

use App\Domain\Tenancy\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/** @property int $id */
class SupplierPayment extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'branch_id',
        'supplier_id',
        'entry_date',
        'amount',
        'tender',
        'journal_entry_id',
    ];
}
