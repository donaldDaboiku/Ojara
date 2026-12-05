<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Commerce\Models\CustomerLedgerEntry;
use App\Domain\Commerce\Models\Product;
use App\Domain\Commerce\Models\Sale;
use App\Domain\Commerce\Models\SaleLine;
use App\Domain\Commerce\Models\SaleReturn;
use App\Domain\Ledger\PostingEngine;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RecordReturn
{
    public function __construct(private readonly PostingEngine $engine, private readonly Stock $stock) {}

    /**
     * @param  array{sale_id: int, product_id: int, entry_date: string, quantity: string, tender: string}  $data
     */
    public function handle(User $user, int $businessId, array $data): SaleReturn
    {
        return DB::transaction(function () use ($user, $businessId, $data): SaleReturn {
            $sale = Sale::query()->where('business_id', $businessId)->find($data['sale_id']);
            if (! $sale instanceof Sale) {
                throw new ApiException('sale_not_found', 'That sale is not in this business.', 422);
            }
            $line = SaleLine::query()->where('business_id', $businessId)->where('sale_id', $sale->id)->where('product_id', $data['product_id'])->first();
            if (! $line instanceof SaleLine) {
                throw new ApiException('product_not_found', 'That product is not on this sale.', 422);
            }

            $quantity = Amounts::parse((string) $data['quantity']);
            $remaining = Amounts::parse((string) $line->quantity)->minus(Amounts::parse((string) $line->returned_quantity));
            if (! $quantity->isPositive() || $quantity->isGreaterThan($remaining)) {
                throw new ApiException('invalid_quantity', 'The return is more than the quantity sold.', 422);
            }
            if ($data['tender'] === 'credit' && $sale->customer_id === null) {
                throw new ApiException('customer_required', 'A credit return needs the original customer.', 422);
            }

            $product = Product::query()->where('business_id', $businessId)->find($line->product_id);
            if (! $product instanceof Product) {
                throw new ApiException('product_not_found', 'That product is not in this business.', 422);
            }

            $sell = Amounts::parse(Amounts::mul($quantity, Amounts::parse((string) $line->unit_price)));
            $cost = Amounts::parse(Amounts::mul($quantity, Amounts::parse((string) $line->unit_cost)));
            $locked = $this->stock->lockMany($businessId, (int) $sale->branch_id, [$product->id]);
            $this->stock->receive($locked[$product->id], $quantity, $cost);

            $return = SaleReturn::query()->create([
                'business_id' => $businessId,
                'branch_id' => $sale->branch_id,
                'sale_id' => $sale->id,
                'product_id' => $product->id,
                'entry_date' => $data['entry_date'],
                'quantity' => Amounts::text($quantity),
                'sell_total' => Amounts::text($sell),
                'cost_total' => Amounts::text($cost),
                'tender' => $data['tender'],
            ]);
            $line->update(['returned_quantity' => Amounts::text(Amounts::parse((string) $line->returned_quantity)->plus($quantity))]);

            $creditAccount = $data['tender'] === 'credit' ? '1100' : Amounts::tender($data['tender']);
            $lines = [
                ['account_id' => Amounts::account($businessId, '4100'), 'debit' => Amounts::text($sell), 'credit' => '0.0000'],
                ['account_id' => Amounts::account($businessId, $creditAccount), 'debit' => '0.0000', 'credit' => Amounts::text($sell)],
            ];
            if ($cost->isPositive()) {
                $lines[] = ['account_id' => Amounts::account($businessId, '1200'), 'debit' => Amounts::text($cost), 'credit' => '0.0000'];
                $lines[] = ['account_id' => Amounts::account($businessId, '5000'), 'debit' => '0.0000', 'credit' => Amounts::text($cost)];
            }

            $entry = $this->engine->post($businessId, $user, (int) $sale->branch_id, $data['entry_date'], $lines, 'Return '.$return->id, 'sale_return', (string) $return->id, 'return_posted');
            $return->update(['journal_entry_id' => $entry->id]);

            if ($data['tender'] === 'credit') {
                CustomerLedgerEntry::query()->create([
                    'business_id' => $businessId,
                    'customer_id' => $sale->customer_id,
                    'debit' => '0.0000',
                    'credit' => Amounts::text($sell),
                    'source_type' => 'sale_return',
                    'source_id' => (string) $return->id,
                    'entry_date' => $data['entry_date'],
                ]);
            }

            return $return->refresh();
        });
    }
}
