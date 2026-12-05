<?php

declare(strict_types=1);

namespace App\Domain\Assistant\Models;

use App\Domain\Tenancy\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property int|null $revision_of
 * @property string $status
 * @property string $kind
 * @property array<string, mixed> $payload
 * @property string $source_text
 * @property Carbon $expires_at
 * @property string|null $result_type
 * @property string|null $result_id
 */
class AiActionProposal extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'user_id',
        'revision_of',
        'status',
        'kind',
        'payload',
        'source_text',
        'expires_at',
        'result_type',
        'result_id',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'expires_at' => 'datetime',
        ];
    }
}
