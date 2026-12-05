<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Commerce\Amounts;
use App\Domain\Commerce\Books;
use App\Domain\Commerce\Models\Customer;
use App\Domain\Commerce\Models\Product;
use App\Domain\Commerce\RecordExpense;
use App\Domain\Commerce\RecordOpening;
use App\Domain\Commerce\RecordPayment;
use App\Domain\Commerce\RecordSale;
use App\Domain\Ledger\Money;
use App\Domain\Tenancy\BusinessContext;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CommerceController extends Controller
{
    public function products(): JsonResponse
    {
        return response()->json([
            'data' => Product::query()->orderBy('name')->get(['id', 'name', 'barcode', 'unit', 'sell_price', 'unit_cost']),
        ]);
    }

    public function product(Product $product): JsonResponse
    {
        return response()->json(['data' => $this->productData($product)]);
    }

    public function barcode(string $code): JsonResponse
    {
        $product = Product::query()->where('barcode', $code)->first();
        if (! $product instanceof Product) {
            throw new ApiException('product_not_found', 'No product has that barcode.', 404);
        }

        return response()->json(['data' => $this->productData($product)]);
    }

    public function storeProduct(Request $request): JsonResponse
    {
        Gate::authorize('products.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'unit' => ['required', 'string', 'max:40'],
            'sell_price' => ['required', 'string'],
            'unit_cost' => ['required', 'string'],
            'reorder_level' => ['nullable', 'string'],
            'barcode' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'],
        ]);
        Money::of($data['sell_price']);
        Money::of($data['unit_cost']);
        if (($data['reorder_level'] ?? '') !== '') {
            Money::of($data['reorder_level']);
        }

        $barcode = ($data['barcode'] ?? '') !== '' ? $data['barcode'] : null;
        if ($barcode !== null && Product::query()->where('barcode', $barcode)->exists()) {
            throw new ApiException('barcode_taken', 'That barcode is already on a product.', 422);
        }

        $product = Product::query()->create([
            'business_id' => $this->businessId(),
            'name' => $data['name'],
            'barcode' => $barcode,
            'unit' => $data['unit'],
            'sell_price' => $data['sell_price'],
            'unit_cost' => $data['unit_cost'],
            'reorder_level' => ($data['reorder_level'] ?? '') !== '' ? $data['reorder_level'] : null,
        ]);

        return response()->json(['data' => $this->productData($product)], 201);
    }

    public function customers(): JsonResponse
    {
        return response()->json([
            'data' => Customer::query()->orderBy('name')->get(['id', 'name', 'phone']),
        ]);
    }

    public function customer(Customer $customer): JsonResponse
    {
        return response()->json(['data' => $customer->only(['id', 'name', 'phone'])]);
    }

    public function storeCustomer(Request $request): JsonResponse
    {
        Gate::authorize('customers.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:20'],
        ]);

        $customer = Customer::query()->create([
            'business_id' => $this->businessId(),
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
        ]);

        return response()->json(['data' => $customer->only(['id', 'name', 'phone'])], 201);
    }

    public function storeSale(Request $request, RecordSale $action): JsonResponse
    {
        Gate::authorize('sales.post');
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'entry_date' => ['required', 'date'],
            'paid' => ['required', 'string'],
            'tender' => ['required', 'in:cash,bank,pos'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'string'],
            'lines.*.unit_price' => ['nullable', 'string'],
        ]);

        $sale = $action->handle($this->actor($request), $this->businessId(), $data);
        $credit = Amounts::parse((string) $sale->total)->minus(Amounts::parse((string) $sale->paid));

        return response()->json(['data' => [
            'id' => $sale->id,
            'total' => Money::format((string) $sale->total),
            'cost_total' => Money::format((string) $sale->cost_total),
            'paid' => Money::format((string) $sale->paid),
            'credit' => Amounts::text($credit),
            'journal_entry_id' => $sale->journal_entry_id,
        ]], 201);
    }

    public function storePayment(Request $request, RecordPayment $action): JsonResponse
    {
        Gate::authorize('payments.post');
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'customer_id' => ['required', 'integer'],
            'entry_date' => ['required', 'date'],
            'amount' => ['required', 'string'],
            'tender' => ['required', 'in:cash,bank,pos'],
        ]);

        $payment = $action->handle($this->actor($request), $this->businessId(), $data);

        return response()->json(['data' => [
            'id' => $payment->id,
            'amount' => Money::format((string) $payment->amount),
            'applied' => Money::format((string) $payment->applied),
            'deposit' => Money::format((string) $payment->deposit),
        ]], 201);
    }

    public function storeExpense(Request $request, RecordExpense $action): JsonResponse
    {
        Gate::authorize('expenses.post');
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'account_id' => ['required', 'integer'],
            'entry_date' => ['required', 'date'],
            'amount' => ['required', 'string'],
            'tender' => ['required', 'in:cash,bank,pos'],
            'memo' => ['nullable', 'string', 'max:255'],
        ]);

        $expense = $action->handle($this->actor($request), $this->businessId(), $data);

        return response()->json(['data' => [
            'id' => $expense->id,
            'amount' => Money::format((string) $expense->amount),
        ]], 201);
    }

    public function storeOpening(Request $request, RecordOpening $action): JsonResponse
    {
        Gate::authorize('opening.post');
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'entry_date' => ['required', 'date'],
            'cash' => ['required', 'string'],
            'inventory' => ['required', 'string'],
            'receivables' => ['nullable', 'array'],
            'receivables.*.customer_id' => ['required', 'integer'],
            'receivables.*.amount' => ['required', 'string'],
        ]);

        $opening = $action->handle($this->actor($request), $this->businessId(), $data);

        return response()->json(['data' => [
            'id' => $opening->id,
            'capital' => Money::format((string) $opening->capital),
        ]], 201);
    }

    public function cashbook(Request $request, Books $books): JsonResponse
    {
        Gate::authorize('books.view');
        $data = $request->validate(['date' => ['required', 'date']]);

        return response()->json(['data' => $books->cashbook($data['date'])]);
    }

    public function daily(Request $request, Books $books): JsonResponse
    {
        Gate::authorize('books.view');
        $data = $request->validate(['date' => ['required', 'date']]);

        return response()->json(['data' => $books->daily($data['date'])]);
    }

    public function receivables(Books $books): JsonResponse
    {
        Gate::authorize('books.view');

        return response()->json(['data' => $books->receivables()]);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new ApiException('unauthenticated', 'Sign in again.', 401);
        }

        return $user;
    }

    /**
     * @return array{id: int, name: string, barcode: string|null, unit: string, sell_price: string, unit_cost: string, reorder_level: string|null}
     */
    private function productData(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'barcode' => $product->barcode,
            'unit' => $product->unit,
            'sell_price' => (string) $product->sell_price,
            'unit_cost' => (string) $product->unit_cost,
            'reorder_level' => $product->reorder_level === null ? null : (string) $product->reorder_level,
        ];
    }

    private function businessId(): int
    {
        $id = app(BusinessContext::class)->id;
        if ($id === null) {
            throw new ApiException('business_not_found', 'Not found.', 404);
        }

        return $id;
    }
}
