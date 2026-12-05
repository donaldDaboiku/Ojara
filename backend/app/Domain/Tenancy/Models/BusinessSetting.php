<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use Illuminate\Database\Eloquent\Model;

class BusinessSetting extends Model
{
    protected $fillable = [
        'business_id',
        'currency',
        'timezone',
        'business_day_cutoff',
        'allow_negative_stock',
        'vat_enabled',
    ];

    protected function casts(): array
    {
        return [
            'allow_negative_stock' => 'boolean',
            'vat_enabled' => 'boolean',
        ];
    }
}
