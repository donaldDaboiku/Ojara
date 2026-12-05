<?php

use App\Http\Controllers\Api\V1\AssistantController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BusinessController;
use App\Http\Controllers\Api\V1\CommerceController;
use App\Http\Controllers\Api\V1\StockController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:auth');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:auth');
    Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:auth');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:auth');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::get('tokens', [AuthController::class, 'tokens']);
        Route::delete('tokens/{id}', [AuthController::class, 'revoke']);
    });
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('businesses', [BusinessController::class, 'index']);
    Route::post('businesses', [BusinessController::class, 'store']);

    Route::middleware('business')->group(function (): void {
        Route::get('businesses/current', [BusinessController::class, 'current']);
        Route::patch('businesses/current', [BusinessController::class, 'update']);
        Route::get('branches', [BusinessController::class, 'branches']);
        Route::get('branches/{branch}', [BusinessController::class, 'branch']);
        Route::get('settings', [BusinessController::class, 'settings']);
        Route::patch('settings', [BusinessController::class, 'updateSettings']);
        Route::get('accounts', [BusinessController::class, 'accounts']);
        Route::get('members', [BusinessController::class, 'members']);
        Route::post('members', [BusinessController::class, 'addMember']);
        Route::patch('members/{id}', [BusinessController::class, 'updateMember']);
        Route::get('reports/trial-balance', [BusinessController::class, 'trialBalance']);
        Route::get('audit-logs', [BusinessController::class, 'audit']);
        Route::post('journal-entries', [BusinessController::class, 'storeJournal'])->middleware('idempotent');
        Route::post('journal-entries/{journalEntry}/reversals', [BusinessController::class, 'reverseJournal'])->middleware('idempotent');

        Route::get('products', [CommerceController::class, 'products']);
        Route::post('products', [CommerceController::class, 'storeProduct']);
        Route::get('barcodes/{code}', [CommerceController::class, 'barcode'])->where('code', '[A-Za-z0-9][A-Za-z0-9._-]{0,63}');
        Route::get('products/{product}', [CommerceController::class, 'product']);
        Route::get('customers', [CommerceController::class, 'customers']);
        Route::post('customers', [CommerceController::class, 'storeCustomer']);
        Route::get('customers/{customer}', [CommerceController::class, 'customer']);
        Route::post('sales', [CommerceController::class, 'storeSale'])->middleware('idempotent');
        Route::post('customer-payments', [CommerceController::class, 'storePayment'])->middleware('idempotent');
        Route::post('expenses', [CommerceController::class, 'storeExpense'])->middleware('idempotent');
        Route::post('opening-balances', [CommerceController::class, 'storeOpening'])->middleware('idempotent');
        Route::get('reports/cashbook', [CommerceController::class, 'cashbook']);
        Route::get('reports/daily-summary', [CommerceController::class, 'daily']);
        Route::get('reports/receivables', [CommerceController::class, 'receivables']);

        Route::get('suppliers', [StockController::class, 'suppliers']);
        Route::post('suppliers', [StockController::class, 'storeSupplier']);
        Route::get('suppliers/{supplier}', [StockController::class, 'supplier']);
        Route::get('suppliers/{supplier}/statement', [StockController::class, 'statement']);
        Route::post('purchases', [StockController::class, 'storePurchase'])->middleware('idempotent');
        Route::post('supplier-payments', [StockController::class, 'storeSupplierPayment'])->middleware('idempotent');
        Route::post('sale-returns', [StockController::class, 'storeReturn'])->middleware('idempotent');
        Route::post('stocktakes', [StockController::class, 'storeStocktake'])->middleware('idempotent');
        Route::get('sales/{sale}/receipt', [StockController::class, 'receipt']);
        Route::get('customers/{customer}/statement', [StockController::class, 'customerStatement']);
        Route::get('reports/payables', [StockController::class, 'payables']);
        Route::get('reports/profit', [StockController::class, 'profit']);
        Route::get('reports/cash-flow', [StockController::class, 'cashFlow']);
        Route::get('reports/low-stock', [StockController::class, 'lowStock']);

        Route::post('assistant/messages', [AssistantController::class, 'message']);
        Route::post('assistant/receipts', [AssistantController::class, 'receipt']);
        Route::get('assistant/proposals', [AssistantController::class, 'index']);
        Route::post('assistant/proposals/{proposal}/confirm', [AssistantController::class, 'confirm'])->middleware('idempotent');
        Route::post('assistant/proposals/{proposal}/reject', [AssistantController::class, 'reject']);
        Route::post('assistant/proposals/{proposal}/revisions', [AssistantController::class, 'revise']);
    });
});
