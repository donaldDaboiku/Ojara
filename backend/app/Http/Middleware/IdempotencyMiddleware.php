<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Tenancy\BusinessContext;
use App\Exceptions\ApiException;
use App\Exceptions\IdempotencyDiscard;
use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class IdempotencyMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->header('Idempotency-Key', '');

        if (! Str::isUuid($key)) {
            throw new ApiException('idempotency_key_required', 'A UUID Idempotency-Key header is required.', 400);
        }

        $hash = hash('sha256', $request->getContent());
        $businessId = app(BusinessContext::class)->id;
        if ($businessId === null) {
            throw new ApiException('business_not_found', 'Not found.', 404);
        }
        $userId = (int) $request->user()->id;

        for ($attempt = 0; $attempt < 40; $attempt++) {
            $replay = $this->stored($businessId, $userId, $key, $hash);
            if ($replay instanceof Response) {
                return $replay;
            }

            try {
                return DB::transaction(function () use ($next, $request, $businessId, $userId, $key, $hash): Response {
                    $replay = $this->stored($businessId, $userId, $key, $hash, true);
                    if ($replay instanceof Response) {
                        return $replay;
                    }

                    IdempotencyKey::query()->create([
                        'business_id' => $businessId,
                        'user_id' => $userId,
                        'idempotency_key' => $key,
                        'request_hash' => $hash,
                    ]);

                    $response = $next($request);
                    if ($response->getStatusCode() >= 400) {
                        throw new IdempotencyDiscard($response);
                    }

                    IdempotencyKey::query()
                        ->where('business_id', $businessId)
                        ->where('user_id', $userId)
                        ->where('idempotency_key', $key)
                        ->update([
                            'response_status' => $response->getStatusCode(),
                            'response_body' => $response->getContent(),
                        ]);

                    return $response;
                });
            } catch (IdempotencyDiscard $discard) {
                return $discard->response;
            } catch (UniqueConstraintViolationException) {
                usleep(50000);
            } catch (QueryException $exception) {
                if (! str_contains($exception->getMessage(), 'Deadlock') && ! str_contains($exception->getMessage(), '1213')) {
                    throw $exception;
                }
                usleep(50000);
            }
        }

        throw new ApiException('idempotency_in_progress', 'The original request is still running.', 409);
    }

    private function stored(int $businessId, int $userId, string $key, string $hash, bool $lock = false): ?Response
    {
        $query = IdempotencyKey::query()
            ->where('business_id', $businessId)
            ->where('user_id', $userId)
            ->where('idempotency_key', $key);

        if ($lock) {
            $query->lockForUpdate();
        }

        $row = $query->first();
        if (! $row || $row->response_status === null) {
            return null;
        }

        if (! hash_equals($row->request_hash, $hash)) {
            throw new ApiException('idempotency_conflict', 'This idempotency key was already used with a different request.', 409);
        }

        return response($row->response_body, $row->response_status)
            ->header('Content-Type', 'application/json')
            ->header('Idempotent-Replayed', 'true');
    }
}
