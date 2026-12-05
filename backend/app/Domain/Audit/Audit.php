<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use App\Domain\Tenancy\BusinessContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;

class Audit
{
    public static function record(string $action, ?Model $subject = null, array $metadata = [], ?int $userId = null): AuditLog
    {
        return AuditLog::query()->create([
            'business_id' => app(BusinessContext::class)->id,
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'metadata' => $metadata === [] ? null : $metadata,
            'ip' => Request::ip(),
        ]);
    }
}
