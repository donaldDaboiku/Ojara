<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Commerce\Models\Customer;
use App\Domain\Commerce\Models\CustomerLedgerEntry;
use App\Domain\Commerce\Models\Product;
use App\Domain\Commerce\Models\Sale;
use App\Domain\Commerce\Models\SaleLine;
use App\Domain\Ledger\PostingEngine;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\BusinessSetting;
use App\Exceptions\ApiException;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

class RecordSale
{
    public function __construct(private readonly PostingEngine $engine, private readonly Stock $stock) {}

    /**
     * @param  array{branch_id: int, entry_date: string, paid: string, tender: string, customer_id?: int|null, lines: list<array{product_id: int, quantity: string, unit_price?: string}>}  $data
     */
    public function handle(User $user, int $businessId, array $data): Sale
    {
        return DB::transaction(function () use ($user, $businessId, $data): Sale {
            if (! Branch::query()->where('business_id', $businessId)->whereKey($data['branch_id'])->exists()) {
                throw new ApiException('branch_not_found', 'The branch is not in this business.', 422);
            }

            $ids = [];
            foreach ($data['lines'] as $line) {
                $ids[] = (int) $line['product_id'];
            }
            $locked = $this->stock->lockMany($businessId, (int) $data['branch_id'], $ids);
            $allowNegative = (bool) BusinessSetting::query()->where('business_id', $businessId)->value('allow_negative_stock');

            $total = BigDecimal::zero();
            $cost = BigDecimal::zero();
            $prepared = [];

            foreach ($data['lines'] as $line) {
                $product = Product::query()->where('business_id', $businessId)->find($line['product_id']);
                if (! $product instanceof Product || ! isset($locked[$product->id])) {
                    throw new ApiException('product_not_found', 'That product is not in this business.', 422);
                }

                $quantity = Amounts::parse((string) $line['quantity']);
                if (! $quantity->isPositive()) {
                    throw new ApiException('invalid_quantity', 'Quantity must be greater than zero.', 422);
                }

                $price = Amounts::parse((string) ($line['unit_price'] ?? $product->sell_price));
                $unitCost = $this->stock->unitCost($locked[$product->id], $product);
                $lineTotal = Amounts::mul($quantity, $price);
                $lineCost = Amounts::mul($quantity, $unitCost);
                $total = $total->plus($lineTotal);
                $cost = $cost->plus($lineCost);
                $prepared[] = [
                    'product_id' => $product->id,
                    'quantity' => Amounts::text($quantity),
                    'unit_price' => Amounts::text($price),
                    'unit_cost' => Amounts::text($unitCost),
                    'line_total' => $lineTotal,
                    'line_cost' => $lineCost,
                ];
                $this->stock->issue($locked[$product->id], $quantity, $allowNegative);
            }

            if (! $total->isPositive()) {
                throw new ApiException('invalid_sale', 'The sale total must be greater than zero.', 422);
            }

            $paid = Amounts::parse((string) $data['paid']);
            if ($paid->isGreaterThan($total)) {
                throw new ApiException('payment_exceeds_sale', 'A sale cannot take more than its total. Record the extra as a customer payment.', 422);
            }

            $credit = $total->minus($paid);
            $customer = $this->customer($businessId, $data['customer_id'] ?? null);
            if ($credit->isPositive() && ! $customer instanceof Customer) {
                throw new ApiException('customer_required', 'A credit sale needs a customer.', 422);
            }

            $sale = Sale::query()->create([
                'business_id' => $businessId,
                'branch_id' => $data['branch_id'],
                'customer_id' => $customer?->id,
                'entry_date' => $data['entry_date'],
                'total' => Amounts::text($total),
                'cost_total' => Amounts::text($cost),
                'paid' => Amounts::text($paid),
                'tender' => $data['tender'],
            ]);

            foreach ($prepared as $line) {
                SaleLine::query()->create(['business_id' => $businessId, 'sale_id' => $sale->id] + $line);
            }

            $lines = [];
            $this->push($lines, Amounts::account($businessId, Amounts::tender($data['tender'])), $paid, BigDecimal::zero());
            $this->push($lines, Amounts::account($businessId, '1100'), $credit, BigDecimal::zero());
            $this->push($lines, Amounts::account($businessId, '5000'), $cost, BigDecimal::zero());
            $this->push($lines, Amounts::account($businessId, '4000'), BigDecimal::zero(), $total);
            $this->push($lines, Amounts::account($businessId, '1200'), BigDecimal::zero(), $cost);

            $entry = $this->engine->post($businessId, $user, (int) $data['branch_id'], $data['entry_date'], $lines, 'Sale '.$sale->id, 'sale', (string) $sale->id, 'sale_posted');
            $sale->update(['journal_entry_id' => $entry->id]);

            if ($customer instanceof Customer && $credit->isPositive()) {
                CustomerLedgerEntry::query()->create([
                    'business_id' => $businessId,
                    'customer_id' => $customer->id,
                    'debit' => Amounts::text($credit),
                    'credit' => '0.0000',
                    'source_type' => 'sale',
                    'source_id' => (string) $sale->id,
                    'entry_date' => $data['entry_date'],
                ]);
            }

            return $sale->refresh()->load('lines');
        });
    }

    private function customer(int $businessId, mixed $customerId): ?Customer
    {
        if ($customerId === null || $customerId === '') {
            return null;
        }

        $customer = Customer::query()->where('business_id', $businessId)->find($customerId);
        if (! $customer instanceof Customer) {
            throw new ApiException('customer_not_found', 'That customer is not in this business.', 422);
        }

        return $customer;
    }

    /**
     * @param  list<array{account_id: int, debit: string, credit: string}>  $lines
     */
    private function push(array &$lines, int $accountId, BigDecimal $debit, BigDecimal $credit): void
    {
        if ($debit->isZero() && $credit->isZero()) {
            return;
        }

        $lines[] = [
            'account_id' => $accountId,
            'debit' => $debit->isPositive() ? Amounts::text($debit) : '0.0000',
            'credit' => $credit->isPositive() ? Amounts::text($credit) : '0.0000',
        ];
    }
}
