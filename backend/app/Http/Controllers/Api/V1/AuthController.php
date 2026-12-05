<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Audit\Audit;
use App\Domain\Tenancy\Models\Business;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Roles;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $this->preparePhone($request);
        if ($request->input('email') === '') {
            $request->merge(['email' => null]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'regex:/^\+[1-9]\d{7,14}$/', 'unique:users,phone'],
            'email' => ['nullable', 'email', 'unique:users,email'],
            'password' => ['required', PasswordRule::min(8)],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $user = User::query()->create([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'password' => $data['password'],
        ]);

        Audit::record('login', $user, [], $user->id);

        return response()->json([
            'data' => [
                'token' => $user->createToken($data['device_name'] ?? 'web')->plainTextToken,
                'user' => $this->userPayload($user),
            ],
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $this->preparePhone($request);
        $data = $request->validate([
            'phone' => ['required', 'string'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:120'],
        ]);

        $user = User::query()->where('phone', $data['phone'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            Audit::record('login_failed', $user, [], $user?->id);

            throw new ApiException('invalid_login', 'The phone number or password is wrong.', 422);
        }

        Audit::record('login', $user, [], $user->id);

        return response()->json([
            'data' => [
                'token' => $user->createToken($data['device_name'])->plainTextToken,
                'user' => $this->userPayload($user),
                'businesses' => $this->businesses($user),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        Audit::record('logout', $user, [], $user->id);
        $user->currentAccessToken()->delete();

        return response()->json(['data' => ['message' => 'Logged out.']]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => ['user' => $this->userPayload($request->user())]]);
    }

    public function tokens(Request $request): JsonResponse
    {
        $tokens = $request->user()->tokens()->latest()->paginate(15);

        return response()->json([
            'data' => $tokens->getCollection()->map(fn ($token) => [
                'id' => $token->id,
                'name' => $token->name,
                'last_used_at' => $token->last_used_at,
            ])->values(),
            'meta' => [
                'current_page' => $tokens->currentPage(),
                'last_page' => $tokens->lastPage(),
                'per_page' => $tokens->perPage(),
                'total' => $tokens->total(),
            ],
        ]);
    }

    public function revoke(Request $request, int $id): JsonResponse
    {
        $token = $request->user()->tokens()->whereKey($id)->first();
        if (! $token) {
            throw new ApiException('not_found', 'Not found.', 404);
        }
        $token->delete();

        return response()->json(['data' => ['message' => 'Token revoked.']]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string'],
        ]);

        if (empty($data['email'])) {
            throw new ApiException(
                'password_reset_unavailable',
                'Password reset by email needs an email address. Phone reset arrives with SMS OTP later.',
                422,
            );
        }

        Password::sendResetLink(['email' => $data['email']]);

        return response()->json([
            'data' => ['message' => 'If that email is registered, a reset link is ready.'],
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', PasswordRule::min(8)],
        ]);

        $status = Password::reset($data, function (User $user, string $password): void {
            $user->forceFill(['password' => $password])->save();
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw new ApiException('password_reset_failed', 'The reset link is invalid or expired.', 422);
        }

        return response()->json(['data' => ['message' => 'Password updated.']]);
    }

    private function preparePhone(Request $request): void
    {
        $phone = $request->input('phone');
        if (! is_string($phone)) {
            return;
        }

        $compact = preg_replace('/[\s()-]/', '', $phone);
        if (! is_string($compact) || $compact === '') {
            return;
        }

        if (str_starts_with($compact, '+')) {
            $normal = $compact;
        } elseif (str_starts_with($compact, '234')) {
            $normal = '+'.$compact;
        } elseif (str_starts_with($compact, '0')) {
            $normal = '+234'.substr($compact, 1);
        } elseif (preg_match('/^[789]\d{9}$/', $compact) === 1) {
            $normal = '+234'.$compact;
        } else {
            $normal = $compact;
        }

        $request->merge(['phone' => $normal]);
    }

    /**
     * @return array{id: int, name: string, phone: string, email: ?string}
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'email' => $user->email,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function businesses(User $user): array
    {
        $roles = app(Roles::class);

        $items = [];
        foreach (Membership::query()->where('user_id', $user->id)->with('business')->get() as $membership) {
            $business = $membership->business;
            if (! $business instanceof Business) {
                continue;
            }

            $items[] = [
                'id' => $business->id,
                'name' => $business->name,
                'type' => $business->type,
                'role' => $roles->nameFor($user, $business->id),
            ];
        }

        return $items;
    }
}
