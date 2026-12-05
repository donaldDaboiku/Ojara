<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Tenancy\BusinessContext;
use App\Domain\Tenancy\Models\Membership;
use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BusinessContextMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $header = $request->header('X-Business-Id');

        if ($header === null || $header === '' || ! ctype_digit((string) $header)) {
            throw new ApiException('business_not_found', 'Not found.', 404);
        }

        $businessId = (int) $header;
        $isMember = Membership::query()
            ->where('business_id', $businessId)
            ->where('user_id', $request->user()->id)
            ->exists();

        if (! $isMember) {
            throw new ApiException('business_not_found', 'Not found.', 404);
        }

        app(BusinessContext::class)->set($businessId);
        setPermissionsTeamId($businessId);

        return $next($request);
    }

    public function terminate(): void
    {
        app(BusinessContext::class)->clear();
        setPermissionsTeamId(null);
    }
}
