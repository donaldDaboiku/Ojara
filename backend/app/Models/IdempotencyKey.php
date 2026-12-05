<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IdempotencyKey extends Model
{
    protected $fillable = [
        'business_id',
        'user_id',
        'idempotency_key',
        'request_hash',
        'response_status',
        'response_body',
    ];
}
