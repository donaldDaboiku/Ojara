<?php

use App\Domain\Ledger\Money;
use Illuminate\Support\Facades\DB;

it('hides another business supplier', function () {
    [$tokenA, $businessA] = array_slice(shop(), 0, 2);
    [$tokenB, $businessB] = array_slice(shop(), 0, 2);
    $supplier = businessCall($tokenB, $businessB)->postJson('/api/v1/suppliers', ['name' => 'Dangote'])->assertCreated()->json('data.id');

    businessCall($tokenA, $businessA)->getJson('/api/v1/suppliers/'.$supplier)->assertNotFound();
});

it('posts a purchase with transport and keeps supplier balances level', function () {
    [$token, $businessId, $branchId, $call] = shop();
    $product = $call->postJson('/api/v1/products', [
        'name' => 'Rice',
        'unit' => 'bag',
        'sell_price' => '120000.0000',
        'unit_cost' => '1.0000',
    ])->assertCreated()->json('data.id');
    $supplier = $call->postJson('/api/v1/suppliers', ['name' => 'Farm gate'])->assertCreated()->json('data.id');

    $purchase = $call->postJson('/api/v1/purchases', [
        'branch_id' => $branchId,
        'supplier_id' => $supplier,
        'entry_date' => '2026-11-30',
        'paid' => '0.0000',
        'transport' => '4000.0000',
        'tender' => 'cash',
        'lines' => [['product_id' => $product, 'quantity' => '1', 'unit_cost' => '100000.0000']],
    ], saleKey())->assertCreated();

    $posted = sides($purchase->json('data.journal_entry_id'));
    expect($posted['1200']['debit'])->toBe('104000.0000')
        ->and($posted['2000']['credit'])->toBe('100000.0000')
        ->and($posted['1000']['credit'])->toBe('4000.0000')
        ->and(DB::table('stock_balances')->where('product_id', $product)->value('average_cost'))->toBe('104000.0000');

    $sale = $call->postJson('/api/v1/sales', [
        'branch_id' => $branchId,
        'entry_date' => '2026-11-30',
        'paid' => '120000.0000',
        'tender' => 'cash',
        'lines' => [['product_id' => $product, 'quantity' => '1', 'unit_price' => '120000.0000']],
    ], saleKey())->assertCreated();
    expect(sides($sale->json('data.journal_entry_id'))['5000']['debit'])->toBe('104000.0000');

    $call->postJson('/api/v1/supplier-payments', [
        'branch_id' => $branchId,
        'supplier_id' => $supplier,
        'entry_date' => '2026-11-30',
        'amount' => '100000.0000',
        'tender' => 'cash',
    ], saleKey())->assertCreated();

    $books = businessCall($token, $businessId)->getJson('/api/v1/reports/payables')->assertOk()->json('data');
    expect($books['control'])->toBe($books['subledger'])->toBe('0.0000');

    $profit = businessCall($token, $businessId)->getJson('/api/v1/reports/profit')->assertOk()->json('data');
    expect($profit['gross_profit'])->toBe('16000.0000')
        ->and($profit['net_profit'])->toBe('16000.0000');

    $pdf = businessCall($token, $businessId)->get('/api/v1/sales/'.$sale->json('data.id').'/receipt');
    $pdf->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('pdf')
        ->and($pdf->getContent())->toStartWith('%PDF')
        ->and($pdf->getContent())->toContain('Receipt');
});

it('counts stock, flags an oversell, and lists what is running low', function () {
    [$token, $businessId, $branchId, $call] = shop();
    $product = $call->postJson('/api/v1/products', [
        'name' => 'Soap',
        'unit' => 'bar',
        'sell_price' => '20.0000',
        'unit_cost' => '10.0000',
        'reorder_level' => '9',
    ])->assertCreated()->json('data.id');

    $call->postJson('/api/v1/purchases', [
        'branch_id' => $branchId,
        'entry_date' => '2026-11-30',
        'paid' => '100.0000',
        'transport' => '0.0000',
        'tender' => 'cash',
        'lines' => [['product_id' => $product, 'quantity' => '10', 'unit_cost' => '10.0000']],
    ], saleKey())->assertCreated();

    $count = $call->postJson('/api/v1/stocktakes', [
        'branch_id' => $branchId,
        'product_id' => $product,
        'entry_date' => '2026-11-30',
        'counted' => '8',
    ], saleKey())->assertCreated();
    $entryId = (int) DB::table('stocktakes')->where('id', $count->json('data.id'))->value('journal_entry_id');
    $posted = sides($entryId);
    expect($posted['5100']['debit'])->toBe('20.0000')
        ->and($posted['1200']['credit'])->toBe('20.0000');

    $low = $call->getJson('/api/v1/reports/low-stock?branch_id='.$branchId)->assertOk()->json('data');
    expect($low[0]['name'])->toBe('Soap')
        ->and($low[0]['quantity'])->toBe('8.0000');

    $call->patchJson('/api/v1/settings', ['allow_negative_stock' => false])->assertOk();
    $call->postJson('/api/v1/sales', [
        'branch_id' => $branchId,
        'entry_date' => '2026-11-30',
        'paid' => '180.0000',
        'tender' => 'cash',
        'lines' => [['product_id' => $product, 'quantity' => '9', 'unit_price' => '20.0000']],
    ], saleKey())->assertStatus(422)->assertJsonPath('error.code', 'insufficient_stock');

    $call->patchJson('/api/v1/settings', ['allow_negative_stock' => true])->assertOk();
    $call->postJson('/api/v1/sales', [
        'branch_id' => $branchId,
        'entry_date' => '2026-11-30',
        'paid' => '180.0000',
        'tender' => 'cash',
        'lines' => [['product_id' => $product, 'quantity' => '9', 'unit_price' => '20.0000']],
    ], saleKey())->assertCreated();

    $stock = DB::table('stock_balances')->where('product_id', $product)->first();
    expect(Money::format((string) $stock->quantity))->toBe('-1.0000')
        ->and((bool) $stock->is_negative)->toBeTrue();

    [, $cashier] = registerOwner();
    $call->postJson('/api/v1/members', ['phone' => $cashier['phone'], 'role' => 'Cashier'])->assertCreated();
    $cashierToken = test()->postJson('/api/v1/auth/login', [
        'phone' => $cashier['phone'],
        'password' => 'password123',
        'device_name' => 'till',
    ])->json('data.token');
    businessCall($cashierToken, $businessId)->postJson('/api/v1/purchases', [
        'branch_id' => $branchId,
        'entry_date' => '2026-11-30',
        'paid' => '10.0000',
        'transport' => '0.0000',
        'tender' => 'cash',
        'lines' => [['product_id' => $product, 'quantity' => '1', 'unit_cost' => '10.0000']],
    ], saleKey())->assertForbidden();
});

it('returns a sale and prints a customer statement', function () {
    [$token, $businessId, $branchId, $call] = shop();
    $product = $call->postJson('/api/v1/products', [
        'name' => 'Milk',
        'unit' => 'tin',
        'sell_price' => '500.0000',
        'unit_cost' => '300.0000',
    ])->assertCreated()->json('data.id');
    $customer = $call->postJson('/api/v1/customers', ['name' => 'Bisi'])->assertCreated()->json('data.id');
    $call->postJson('/api/v1/purchases', [
        'branch_id' => $branchId,
        'entry_date' => '2026-11-30',
        'paid' => '300.0000',
        'transport' => '0.0000',
        'tender' => 'cash',
        'lines' => [['product_id' => $product, 'quantity' => '1', 'unit_cost' => '300.0000']],
    ], saleKey())->assertCreated();
    $sale = $call->postJson('/api/v1/sales', [
        'branch_id' => $branchId,
        'customer_id' => $customer,
        'entry_date' => '2026-11-30',
        'paid' => '0.0000',
        'tender' => 'cash',
        'lines' => [['product_id' => $product, 'quantity' => '1', 'unit_price' => '500.0000']],
    ], saleKey())->assertCreated();

    $return = $call->postJson('/api/v1/sale-returns', [
        'sale_id' => $sale->json('data.id'),
        'product_id' => $product,
        'entry_date' => '2026-11-30',
        'quantity' => '1',
        'tender' => 'credit',
    ], saleKey())->assertCreated();
    $posted = sides((int) DB::table('sale_returns')->where('id', $return->json('data.id'))->value('journal_entry_id'));
    expect($posted['4100']['debit'])->toBe('500.0000')
        ->and($posted['1100']['credit'])->toBe('500.0000')
        ->and($posted['1200']['debit'])->toBe('300.0000')
        ->and($posted['5000']['credit'])->toBe('300.0000');

    $profit = $call->getJson('/api/v1/reports/profit')->assertOk()->json('data');
    expect($profit['gross_profit'])->toBe('0.0000');

    $flow = $call->getJson('/api/v1/reports/cash-flow?from=2026-11-30&to=2026-11-30')->assertOk()->json('data');
    expect($flow['outflow'])->toBe('300.0000');

    $pdf = businessCall($token, $businessId)->get('/api/v1/customers/'.$customer.'/statement');
    expect($pdf->getContent())->toStartWith('%PDF')->and($pdf->getContent())->toContain('Statement');
});
