<?php

use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function saleKey(): array
{
    return ['Idempotency-Key' => (string) Str::uuid()];
}

function shop(): array
{
    [$token] = registerOwner();
    $business = openBusiness($token);
    $call = businessCall($token, $business['id']);
    $branchId = $call->getJson('/api/v1/branches')->json('data.0.id');

    return [$token, $business['id'], $branchId, $call];
}

it('hides another business product', function () {
    [$tokenA, $businessA] = array_slice(shop(), 0, 2);
    [$tokenB, $businessB] = array_slice(shop(), 0, 2);
    $product = businessCall($tokenB, $businessB)->postJson('/api/v1/products', [
        'name' => 'Peak milk',
        'unit' => 'tin',
        'sell_price' => '500.0000',
        'unit_cost' => '400.0000',
    ])->assertCreated()->json('data.id');

    businessCall($tokenA, $businessA)->getJson('/api/v1/products/'.$product)->assertNotFound();

    businessCall($tokenA, $businessA)->postJson('/api/v1/sales', [
        'branch_id' => businessCall($tokenA, $businessA)->getJson('/api/v1/branches')->json('data.0.id'),
        'entry_date' => '2026-11-30',
        'paid' => '500.0000',
        'tender' => 'cash',
        'lines' => [['product_id' => $product, 'quantity' => '1', 'unit_price' => '500.0000']],
    ], saleKey())->assertStatus(422)->assertJsonPath('error.code', 'product_not_found');
});

it('posts the partial sale, payment, overpayment and keeps receivables level', function () {
    [$token, $businessId, $branchId, $call] = shop();
    $product = $call->postJson('/api/v1/products', [
        'name' => 'Bag of rice',
        'unit' => 'bag',
        'sell_price' => '45000.0000',
        'unit_cost' => '36000.0000',
    ])->assertCreated()->json('data.id');
    $customer = $call->postJson('/api/v1/customers', ['name' => 'Bisi'])->assertCreated()->json('data.id');

    $sale = $call->postJson('/api/v1/sales', [
        'branch_id' => $branchId,
        'customer_id' => $customer,
        'entry_date' => '2026-11-30',
        'paid' => '20000.0000',
        'tender' => 'cash',
        'lines' => [[
            'product_id' => $product,
            'quantity' => '1',
            'unit_price' => '45000.0000',
        ]],
    ], saleKey())->assertCreated();

    expect($sale->json('data.total'))->toBe('45000.0000')
        ->and($sale->json('data.credit'))->toBe('25000.0000');

    $posted = sides($sale->json('data.journal_entry_id'));
    expect($posted['1000']['debit'])->toBe('20000.0000')
        ->and($posted['1100']['debit'])->toBe('25000.0000')
        ->and($posted['5000']['debit'])->toBe('36000.0000')
        ->and($posted['4000']['credit'])->toBe('45000.0000')
        ->and($posted['1200']['credit'])->toBe('36000.0000');

    $payment = $call->postJson('/api/v1/customer-payments', [
        'branch_id' => $branchId,
        'customer_id' => $customer,
        'entry_date' => '2026-11-30',
        'amount' => '12500.0000',
        'tender' => 'cash',
    ], saleKey())->assertCreated();
    expect($payment->json('data.applied'))->toBe('12500.0000')
        ->and($payment->json('data.deposit'))->toBe('0.0000');

    $over = $call->postJson('/api/v1/customer-payments', [
        'branch_id' => $branchId,
        'customer_id' => $customer,
        'entry_date' => '2026-11-30',
        'amount' => '20000.0000',
        'tender' => 'bank',
    ], saleKey())->assertCreated();
    expect($over->json('data.applied'))->toBe('12500.0000')
        ->and($over->json('data.deposit'))->toBe('7500.0000');

    $books = businessCall($token, $businessId)->getJson('/api/v1/reports/receivables')->assertOk()->json('data');
    expect($books['control'])->toBe($books['subledger'])->toBe('0.0000');

    $day = businessCall($token, $businessId)->getJson('/api/v1/reports/daily-summary?date=2026-11-30')->assertOk()->json('data');
    expect($day['sales'])->toBe('45000.0000')
        ->and($day['cash_sales'])->toBe('20000.0000')
        ->and($day['credit_sales'])->toBe('25000.0000');

    $call->postJson('/api/v1/sales', [
        'branch_id' => $branchId,
        'entry_date' => '2026-11-30',
        'paid' => '1000.0000',
        'tender' => 'cash',
        'lines' => [['product_id' => $product, 'quantity' => '1', 'unit_price' => '45000.0000']],
    ], saleKey())->assertStatus(422)->assertJsonPath('error.code', 'customer_required');

    $call->postJson('/api/v1/sales', [
        'branch_id' => $branchId,
        'customer_id' => $customer,
        'entry_date' => '2026-11-30',
        'paid' => '50000.0000',
        'tender' => 'cash',
        'lines' => [['product_id' => $product, 'quantity' => '1', 'unit_price' => '45000.0000']],
    ], saleKey())->assertStatus(422)->assertJsonPath('error.code', 'payment_exceeds_sale');
});

it('records an expense, a cashbook, an opening balance and refuses the wrong roles', function () {
    [$token, $businessId, $branchId, $call] = shop();
    $transport = Account::query()->where('business_id', $businessId)->where('code', '6000')->value('id');

    $call->postJson('/api/v1/expenses', [
        'branch_id' => $branchId,
        'account_id' => $transport,
        'entry_date' => '2026-11-30',
        'amount' => '1500.0000',
        'tender' => 'cash',
        'memo' => 'Delivery',
    ], saleKey())->assertCreated();

    $cashbook = $call->getJson('/api/v1/reports/cashbook?date=2026-11-30')->assertOk()->json('data.accounts.0');
    expect($cashbook['code'])->toBe('1000')
        ->and($cashbook['credit'])->toBe('1500.0000');

    $customer = $call->postJson('/api/v1/customers', ['name' => 'Ada'])->assertCreated()->json('data.id');
    $opening = $call->postJson('/api/v1/opening-balances', [
        'branch_id' => $branchId,
        'entry_date' => '2026-11-01',
        'cash' => '1000.0000',
        'inventory' => '2000.0000',
        'receivables' => [['customer_id' => $customer, 'amount' => '500.0000']],
    ], saleKey())->assertCreated();
    expect($opening->json('data.capital'))->toBe('3500.0000');
    $call->postJson('/api/v1/opening-balances', [
        'branch_id' => $branchId,
        'entry_date' => '2026-11-01',
        'cash' => '1.0000',
        'inventory' => '0.0000',
    ], saleKey())->assertStatus(422)->assertJsonPath('error.code', 'opening_exists');

    $cogs = Account::query()->where('business_id', $businessId)->where('code', '5000')->value('id');
    $call->postJson('/api/v1/expenses', [
        'branch_id' => $branchId,
        'account_id' => $cogs,
        'entry_date' => '2026-11-30',
        'amount' => '100.0000',
        'tender' => 'cash',
    ], saleKey())->assertStatus(422)->assertJsonPath('error.code', 'expense_account_required');

    $books = $call->getJson('/api/v1/reports/receivables')->assertOk()->json('data');
    expect($books['control'])->toBe($books['subledger'])->toBe('500.0000');

    [, $cashier] = registerOwner();
    [, $store] = registerOwner();
    $product = $call->postJson('/api/v1/products', [
        'name' => 'Soap',
        'unit' => 'bar',
        'sell_price' => '500.0000',
        'unit_cost' => '300.0000',
    ])->assertCreated()->json('data.id');
    $call->postJson('/api/v1/members', ['phone' => $cashier['phone'], 'role' => 'Cashier'])->assertCreated();
    $call->postJson('/api/v1/members', ['phone' => $store['phone'], 'role' => 'Storekeeper'])->assertCreated();

    $cashierToken = test()->postJson('/api/v1/auth/login', [
        'phone' => $cashier['phone'],
        'password' => 'password123',
        'device_name' => 'till',
    ])->assertOk()->json('data.token');
    $storeToken = test()->postJson('/api/v1/auth/login', [
        'phone' => $store['phone'],
        'password' => 'password123',
        'device_name' => 'store',
    ])->assertOk()->json('data.token');

    businessCall($cashierToken, $businessId)->postJson('/api/v1/expenses', [
        'branch_id' => $branchId,
        'account_id' => $transport,
        'entry_date' => '2026-11-30',
        'amount' => '100.0000',
        'tender' => 'cash',
    ], saleKey())->assertForbidden();

    businessCall($storeToken, $businessId)->postJson('/api/v1/sales', [
        'branch_id' => $branchId,
        'entry_date' => '2026-11-30',
        'paid' => '500.0000',
        'tender' => 'cash',
        'lines' => [[
            'product_id' => $product,
            'quantity' => '1',
            'unit_price' => '500.0000',
        ]],
    ], saleKey())->assertForbidden();
});

it('replays a sale idempotency key', function () {
    [$token, $businessId, $branchId, $call] = shop();
    $product = $call->postJson('/api/v1/products', [
        'name' => 'Soap',
        'unit' => 'bar',
        'sell_price' => '500.0000',
        'unit_cost' => '300.0000',
    ])->assertCreated()->json('data.id');
    $body = [
        'branch_id' => $branchId,
        'entry_date' => '2026-11-30',
        'paid' => '500.0000',
        'tender' => 'cash',
        'lines' => [['product_id' => $product, 'quantity' => '1', 'unit_price' => '500.0000']],
    ];
    $idem = saleKey();
    $first = businessCall($token, $businessId)->postJson('/api/v1/sales', $body, $idem)->assertCreated();
    $second = businessCall($token, $businessId)->postJson('/api/v1/sales', $body, $idem)->assertCreated();

    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and(DB::table('sales')->where('business_id', $businessId)->count())->toBe(1);
});

function sides(int $entryId): array
{
    $rows = DB::table('journal_lines')
        ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
        ->where('journal_lines.journal_entry_id', $entryId)
        ->get(['accounts.code', 'journal_lines.debit', 'journal_lines.credit']);

    $sides = [];
    foreach ($rows as $row) {
        $sides[(string) $row->code] = [
            'debit' => Money::format((string) $row->debit),
            'credit' => Money::format((string) $row->credit),
        ];
    }

    return $sides;
}
