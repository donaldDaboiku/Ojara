<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Commerce\Amounts;
use App\Domain\Commerce\Books;
use App\Domain\Commerce\Models\Customer;
use App\Domain\Commerce\Models\Sale;
use App\Domain\Commerce\Models\SaleLine;
use App\Domain\Commerce\Models\Supplier;
use App\Domain\Commerce\PlainPdf;
use App\Domain\Commerce\RecordPurchase;
use App\Domain\Commerce\RecordReturn;
use App\Domain\Commerce\RecordStocktake;
use App\Domain\Commerce\RecordSupplierPayment;
use App\Domain\Ledger\Money;
use App\Domain\Tenancy\BusinessContext;
use App\Domain\Tenancy\Models\Business;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class StockController extends Controller
{
    public function suppliers(): JsonResponse
    {
        return response()->json(['data' => Supplier::query()->orderBy('name')->get(['id', 'name', 'phone'])]);
    }

    public function supplier(Supplier $supplier): JsonResponse
    {
        return response()->json(['data' => $supplier->only(['id', 'name', 'phone'])]);
    }

    public function storeSupplier(Request $request): JsonResponse
    {
        Gate::authorize('suppliers.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:20'],
        ]);
        $supplier = Supplier::query()->create([
            'business_id' => $this->businessId(),
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
        ]);

        return response()->json(['data' => $supplier->only(['id', 'name', 'phone'])], 201);
    }

    public function storePurchase(Request $request, RecordPurchase $action): JsonResponse
    {
        Gate::authorize('purchases.post');
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'supplier_id' => ['nullable', 'integer'],
            'entry_date' => ['required', 'date'],
            'paid' => ['required', 'string'],
            'transport' => ['required', 'string'],
            'tender' => ['required', 'in:cash,bank,pos'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'string'],
            'lines.*.unit_cost' => ['required', 'string'],
        ]);
        $purchase = $action->handle($this->actor($request), $this->businessId(), $data);

        return response()->json(['data' => [
            'id' => $purchase->id,
            'goods_total' => Money::format((string) $purchase->goods_total),
            'transport' => Money::format((string) $purchase->transport),
            'journal_entry_id' => $purchase->journal_entry_id,
        ]], 201);
    }

    public function storeSupplierPayment(Request $request, RecordSupplierPayment $action): JsonResponse
    {
        Gate::authorize('purchases.post');
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'supplier_id' => ['required', 'integer'],
            'entry_date' => ['required', 'date'],
            'amount' => ['required', 'string'],
            'tender' => ['required', 'in:cash,bank,pos'],
        ]);
        $payment = $action->handle($this->actor($request), $this->businessId(), $data);

        return response()->json(['data' => ['id' => $payment->id]], 201);
    }

    public function storeReturn(Request $request, RecordReturn $action): JsonResponse
    {
        Gate::authorize('returns.post');
        $data = $request->validate([
            'sale_id' => ['required', 'integer'],
            'product_id' => ['required', 'integer'],
            'entry_date' => ['required', 'date'],
            'quantity' => ['required', 'string'],
            'tender' => ['required', 'in:cash,bank,pos,credit'],
        ]);
        $return = $action->handle($this->actor($request), $this->businessId(), $data);

        return response()->json(['data' => [
            'id' => $return->id,
            'sell_total' => Money::format((string) $return->sell_total),
            'cost_total' => Money::format((string) $return->cost_total),
        ]], 201);
    }

    public function storeStocktake(Request $request, RecordStocktake $action): JsonResponse
    {
        Gate::authorize('stock.adjust');
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'product_id' => ['required', 'integer'],
            'entry_date' => ['required', 'date'],
            'counted' => ['required', 'string'],
        ]);
        $count = $action->handle($this->actor($request), $this->businessId(), $data);

        return response()->json(['data' => ['id' => $count->id]], 201);
    }

    public function payables(Books $books): JsonResponse
    {
        Gate::authorize('books.view');

        return response()->json(['data' => $books->payables()]);
    }

    public function profit(Books $books): JsonResponse
    {
        Gate::authorize('books.view');

        return response()->json(['data' => $books->profit()]);
    }

    public function cashFlow(Request $request, Books $books): JsonResponse
    {
        Gate::authorize('books.view');
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date']]);

        return response()->json(['data' => $books->cashFlow($data['from'], $data['to'])]);
    }

    public function lowStock(Request $request, Books $books): JsonResponse
    {
        Gate::authorize('stock.adjust');
        $data = $request->validate(['branch_id' => ['required', 'integer']]);

        return response()->json(['data' => $books->lowStock((int) $data['branch_id'])]);
    }

    public function receipt(Sale $sale): Response
    {
        $lines = SaleLine::query()->where('sale_id', $sale->id)->get();
        $rows = [$sale->entry_date->format('Y-m-d')];
        foreach ($lines as $line) {
            $name = (string) DB::table('products')->where('id', $line->product_id)->value('name');
            $rows[] = $name.'  '.$line->quantity.' x '.$line->unit_price;
        }
        $rows[] = 'Total '.$sale->total;
        $rows[] = 'Paid '.$sale->paid;
        $title = Amounts::parse((string) $sale->paid)->isLessThan(Amounts::parse((string) $sale->total)) ? 'Invoice' : 'Receipt';
        $business = Business::query()->find($sale->business_id);
        $name = $business instanceof Business ? (string) $business->name : '';

        return $this->pdf($title.' '.$name, $rows, 'sale-'.$sale->id.'.pdf');
    }

    public function statement(Supplier $supplier): Response
    {
        $rows = DB::table('supplier_ledger_entries')->where('supplier_id', $supplier->id)->orderBy('id')->get();
        $lines = [];
        foreach ($rows as $row) {
            $lines[] = $row->entry_date.'  '.$row->source_type.'  debit '.$row->debit.'  credit '.$row->credit;
        }

        return $this->pdf('Statement '.$supplier->name, $lines === [] ? ['No rows yet.'] : $lines, 'supplier-'.$supplier->id.'.pdf');
    }

    public function customerStatement(Customer $customer): Response
    {
        $rows = DB::table('customer_ledger_entries')->where('customer_id', $customer->id)->where('business_id', $customer->business_id)->orderBy('id')->get();
        $lines = [];
        foreach ($rows as $row) {
            $lines[] = $row->entry_date.'  '.$row->source_type.'  debit '.$row->debit.'  credit '.$row->credit;
        }

        return $this->pdf('Statement '.$customer->name, $lines === [] ? ['No rows yet.'] : $lines, 'customer-'.$customer->id.'.pdf');
    }

    /**
     * @param  list<string>  $lines
     */
    private function pdf(string $title, array $lines, string $filename): Response
    {
        return response(PlainPdf::render($title, $lines), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new ApiException('unauthenticated', 'Sign in again.', 401);
        }

        return $user;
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
