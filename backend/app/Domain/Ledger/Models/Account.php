<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Models;

use App\Domain\Tenancy\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $type
 */
class Account extends Model
{
    use BelongsToBusiness;

    protected $fillable = ['business_id', 'code', 'name', 'type'];
}
