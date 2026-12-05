<?php

use App\Domain\Audit\AuditLog;
use App\Domain\Ledger\Exceptions\ImmutableRecord;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Ledger\PostingEngine;
use App\Domain\Ledger\TrialBalance;
use App\Domain\Tenancy\BusinessContext;
use App\Domain\Tenancy\Models\Branch;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function registerOwner(?string $email = null): array
{
    $payload = [
        'name' => 'Ada',
        'phone' => '+23480'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
        'password' => 'password123',
        'device_name' => 'test',
    ];
    if ($email) {
        $payload['email'] = $email;
    }

    $response = test()->postJson('/api/v1/auth/register', $payload);
    $response->assertCreated();

    return [$response->json('data.token'), $payload];
}

function openBusiness(string $token, string $name = 'Ada Shop'): array
{
    $response = test()->withToken($token)->postJson('/api/v1/businesses', [
        'name' => $name,
        'type' => 'retail',
    ]);
    $response->assertCreated();

    return $response->json('data');
}

function businessCall(string $token, int $businessId)
{
    return test()->withToken($token)->withHeader('X-Business-Id', (string) $businessId);
}

it('accepts a local phone number', function () {
    $response = test()->postJson('/api/v1/auth/register', [
        'name' => 'Bola',
        'phone' => '0803 555 0199',
        'password' => 'password123',
        'device_name' => 'web',
    ]);

    $response->assertCreated();
    expect($response->json('data.user.phone'))->toBe('+2348035550199');

    test()->postJson('/api/v1/auth/login', [
        'phone' => '08035550199',
        'password' => 'password123',
        'device_name' => 'web',
    ])->assertOk();
});

it('registers, rejects a bad login, and revokes a token', function () {
    [$token, $payload] = registerOwner('ada@example.com');

    test()->postJson('/api/v1/auth/login', [
        'phone' => $payload['phone'],
        'password' => 'wrong-password',
        'device_name' => 'phone',
    ])->assertStatus(422);

    expect(AuditLog::query()->where('action', 'login_failed')->count())->toBe(1);
    expect(AuditLog::query()->where('action', 'login')->count())->toBeGreaterThan(0);

    $login = test()->postJson('/api/v1/auth/login', [
        'phone' => $payload['phone'],
        'password' => 'password123',
        'device_name' => 'phone',
    ])->assertOk();

    $second = $login->json('data.token');
    $tokenId = (int) explode('|', $second, 2)[0];

    test()->withToken($second)->deleteJson('/api/v1/auth/tokens/'.$tokenId)->assertOk();
    auth()->forgetGuards();
    test()->withToken($second)->getJson('/api/v1/auth/me')->assertUnauthorized();

    test()->withToken($token)->getJson('/api/v1/auth/me')->assertOk()
        ->assertHeader('X-Request-Id');
});

it('tells a phone-only account that email reset comes later', function () {
    registerOwner();

    test()->postJson('/api/v1/auth/forgot-password', ['phone' => '+2348011111111'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'password_reset_unavailable');
});

it('sends a password reset when the account has an email', function () {
    [, $payload] = registerOwner('ada@example.com');

    test()->postJson('/api/v1/auth/forgot-password', ['email' => $payload['email']])->assertOk();

    expect(DB::table('password_reset_tokens')->where('email', $payload['email'])->count())->toBe(1);
});

it('creates one branch, the chart, and settings in one business', function () {
    [$token] = registerOwner();
    $business = openBusiness($token);
    $call = businessCall($token, $business['id']);

    expect($call->getJson('/api/v1/branches')->json('data'))->toHaveCount(1)
        ->and($call->getJson('/api/v1/accounts')->json('data'))->toHaveCount(count(config('chart.accounts')))
        ->and($call->getJson('/api/v1/settings')->json('data.currency'))->toBe('NGN')
        ->and($call->getJson('/api/v1/settings')->json('data.allow_negative_stock'))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'business_created')->count())->toBe(1);
});

it('hides another business record and rejects a foreign business header', function () {
    [$tokenA] = registerOwner();
    [$tokenB] = registerOwner();
    $businessA = openBusiness($tokenA, 'Shop A');
    $businessB = openBusiness($tokenB, 'Shop B');
    $branchB = businessCall($tokenB, $businessB['id'])->getJson('/api/v1/branches')->json('data.0.id');

    businessCall($tokenA, $businessA['id'])
        ->getJson('/api/v1/branches/'.$branchB)
        ->assertNotFound();

    $before = JournalEntry::withoutGlobalScopes()->count();
    test()->withToken($tokenA)
        ->withHeader('X-Business-Id', (string) $businessB['id'])
        ->postJson('/api/v1/journal-entries', [], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertNotFound();

    expect(JournalEntry::withoutGlobalScopes()->count())->toBe($before);
});

it('rejects a child row that points at another business', function () {
    [$tokenA] = registerOwner();
    [$tokenB] = registerOwner();
    $businessA = openBusiness($tokenA, 'Shop A');
    $businessB = openBusiness($tokenB, 'Shop B');
    $accountB = Account::withoutGlobalScopes()->where('business_id', $businessB['id'])->where('code', '1000')->first();
    $entryA = businessCall($tokenA, $businessA['id'])->postJson('/api/v1/journal-entries', journalBody($tokenA, $businessA['id']), [
        'Idempotency-Key' => (string) Str::uuid(),
    ])->assertCreated()->json('data.id');

    expect(fn () => JournalLine::withoutGlobalScopes()->create([
        'business_id' => $businessA['id'],
        'journal_entry_id' => $entryA,
        'account_id' => $accountB->id,
        'branch_id' => Branch::withoutGlobalScopes()->where('business_id', $businessA['id'])->value('id'),
        'debit' => '1.0000',
        'credit' => '0.0000',
    ]))->toThrow(QueryException::class);
});

it('posts a balanced entry, reverses it, and refuses edits', function () {
    [$token] = registerOwner();
    $business = openBusiness($token);
    $created = businessCall($token, $business['id'])->postJson('/api/v1/journal-entries', journalBody($token, $business['id']), [
        'Idempotency-Key' => (string) Str::uuid(),
    ])->assertCreated();

    $entry = JournalEntry::query()->find($created->json('data.id'));
    expect(fn () => $entry->update(['memo' => 'changed']))->toThrow(ImmutableRecord::class);
    expect(fn () => $entry->lines()->first()->delete())->toThrow(ImmutableRecord::class);

    $reversed = businessCall($token, $business['id'])->postJson('/api/v1/journal-entries/'.$entry->id.'/reversals', [], [
        'Idempotency-Key' => (string) Str::uuid(),
    ])->assertCreated();

    expect($reversed->json('data.reverses_entry_id'))->toBe($entry->id);

    $report = businessCall($token, $business['id'])->getJson('/api/v1/reports/trial-balance')->assertOk()->json('data');
    expect($report['debit'])->toBe($report['credit']);

    $net = JournalLine::query()->get()->groupBy('account_id')->every(function ($lines) {
        $debit = $lines->sum(fn ($line) => (float) $line->debit);
        $credit = $lines->sum(fn ($line) => (float) $line->credit);

        return abs($debit - $credit) < 0.00001;
    });
    expect($net)->toBeTrue();
    expect(AuditLog::query()->where('action', 'journal_posted')->count())->toBe(1);
    expect(AuditLog::query()->where('action', 'journal_reversed')->count())->toBe(1);
});

it('rejects an unbalanced entry and another business account', function () {
    [$tokenA] = registerOwner();
    [$tokenB] = registerOwner();
    $businessA = openBusiness($tokenA, 'Shop A');
    $businessB = openBusiness($tokenB, 'Shop B');
    $body = journalBody($tokenA, $businessA['id']);
    $body['lines'][1]['credit'] = '5.0000';

    businessCall($tokenA, $businessA['id'])->postJson('/api/v1/journal-entries', $body, [
        'Idempotency-Key' => (string) Str::uuid(),
    ])->assertStatus(422)->assertJsonPath('error.code', 'unbalanced_entry');

    $foreign = Account::withoutGlobalScopes()->where('business_id', $businessB['id'])->where('code', '3000')->first();
    $body = journalBody($tokenA, $businessA['id']);
    $body['lines'][1]['account_id'] = $foreign->id;

    businessCall($tokenA, $businessA['id'])->postJson('/api/v1/journal-entries', $body, [
        'Idempotency-Key' => (string) Str::uuid(),
    ])->assertStatus(422)->assertJsonPath('error.code', 'account_not_found');
});

it('keeps the trial balance level after one thousand entries', function () {
    [$token] = registerOwner();
    $business = openBusiness($token);
    $body = journalBody($token, $business['id']);
    $cash = $body['lines'][0]['account_id'];
    $capital = $body['lines'][1]['account_id'];
    $branch = $body['branch_id'];

    $engine = app(PostingEngine::class);
    $user = User::query()->first();
    app(BusinessContext::class)->set($business['id']);

    for ($i = 0; $i < 1000; $i++) {
        $amount = $i + 1;
        $engine->post($business['id'], $user, $branch, '2026-11-30', [
            ['account_id' => $cash, 'debit' => $amount.'.0000', 'credit' => '0.0000'],
            ['account_id' => $capital, 'debit' => '0.0000', 'credit' => $amount.'.0000'],
        ]);
    }

    $report = app(TrialBalance::class)->report();
    expect($report['debit'])->toBe($report['credit']);
});

it('replays an idempotency key and conflicts when the body changes', function () {
    [$token] = registerOwner();
    $business = openBusiness($token);
    $key = (string) Str::uuid();
    $body = journalBody($token, $business['id']);
    $first = businessCall($token, $business['id'])->postJson('/api/v1/journal-entries', $body, ['Idempotency-Key' => $key])->assertCreated();
    $second = businessCall($token, $business['id'])->postJson('/api/v1/journal-entries', $body, ['Idempotency-Key' => $key])->assertCreated();

    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and(JournalEntry::query()->count())->toBe(1);

    $body['memo'] = 'different';
    businessCall($token, $business['id'])->postJson('/api/v1/journal-entries', $body, ['Idempotency-Key' => $key])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'idempotency_conflict');
});

it('stops a cashier and a storekeeper from owner actions', function () {
    [$ownerToken] = registerOwner();
    $business = openBusiness($ownerToken);
    [$cashierToken, $cashier] = registerOwner();
    [$storeToken, $store] = registerOwner();

    businessCall($ownerToken, $business['id'])->postJson('/api/v1/members', [
        'phone' => $cashier['phone'],
        'role' => 'Cashier',
    ])->assertCreated();

    businessCall($ownerToken, $business['id'])->postJson('/api/v1/members', [
        'phone' => $store['phone'],
        'role' => 'Storekeeper',
    ])->assertCreated();

    expect(AuditLog::query()->where('action', 'role_changed')->count())->toBe(2);

    businessCall($cashierToken, $business['id'])->patchJson('/api/v1/settings', [
        'vat_enabled' => true,
    ])->assertForbidden();

    $body = journalBody($ownerToken, $business['id']);

    businessCall($storeToken, $business['id'])->postJson(
        '/api/v1/journal-entries',
        $body,
        ['Idempotency-Key' => (string) Str::uuid()],
    )->assertForbidden();
});

function journalBody(string $token, int $businessId): array
{
    $call = businessCall($token, $businessId);
    $branchId = $call->getJson('/api/v1/branches')->json('data.0.id');
    $accounts = collect($call->getJson('/api/v1/accounts')->json('data'))->keyBy('code');

    return [
        'branch_id' => $branchId,
        'entry_date' => '2026-11-30',
        'memo' => 'Capital',
        'lines' => [
            ['account_id' => $accounts['1000']['id'], 'debit' => '10.0000', 'credit' => '0.0000'],
            ['account_id' => $accounts['3000']['id'], 'debit' => '0.0000', 'credit' => '10.0000'],
        ],
    ];
}
