<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Commerce\Models\Product;
use App\Domain\Commerce\Models\Purchase;
use App\Domain\Commerce\Models\PurchaseLine;
use App\Domain\Commerce\Models\Supplier;
use App\Domain\Commerce\Models\SupplierLedgerEntry;
use App\Domain\Ledger\PostingEngine;
use App\Domain\Tenancy\Models\Branch;
use App\Exceptions\ApiException;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class RecordPurchase
{
    public function __construct(private readonly PostingEngine $engine, private readonly Stock $stock) {}

    /**
     * @param  array{branch_id: int, entry_date: string, paid: string, transport: string, tender: string, supplier_id?: int|null, lines: list<array{product_id: int, quantity: string, unit_cost: string}>}  $data
     */
    public function handle(User $user, int $businessId, array $data): Purchase
    {
        return DB::transaction(function () use ($user, $businessId, $data): Purchase {
            if (! Branch::query()->where('business_id', $businessId)->whereKey($data['branch_id'])->exists()) {
                throw new ApiException('branch_not_found', 'The branch is not in this business.', 422);
            }

            $ids = [];
            foreach ($data['lines'] as $line) {
                $ids[] = (int) $line['product_id'];
            }
            $locked = $this->stock->lockMany($businessId, (int) $data['branch_id'], $ids);

            $goods = BigDecimal::zero();
            $prepared = [];
            foreach ($data['lines'] as $line) {
                $product = Product::query()->where('business_id', $businessId)->find($line['product_id']);
                if (! $product instanceof Product || ! isset($locked[$product->id])) {
                    throw new ApiException('product_not_found', 'That product is not in this business.', 422);
                }
                $quantity = Amounts::parse((string) $line['quantity']);
                $unitCost = Amounts::parse((string) $line['unit_cost']);
                if (! $quantity->isPositive() || ! $unitCost->isPositive()) {
                    throw new ApiException('invalid_quantity', 'Quantity and cost must be greater than zero.', 422);
                }
                $lineTotal = Amounts::parse(Amounts::mul($quantity, $unitCost));
                $goods = $goods->plus($lineTotal);
                $prepared[] = [$product, $quantity, $unitCost, $lineTotal];
            }

            if (! $goods->isPositive()) {
                throw new ApiException('invalid_purchase', 'The purchase total must be greater than zero.', 422);
            }

            $transport = Amounts::parse((string) $data['transport']);
            $paid = Amounts::parse((string) $data['paid']);
            if ($paid->isGreaterThan($goods)) {
                throw new ApiException('payment_exceeds_purchase', 'A purchase cannot pay more than the goods total.', 422);
            }
            $credit = $goods->minus($paid);
            $supplier = $this->supplier($businessId, $data['supplier_id'] ?? null);
            if ($credit->isPositive() && ! $supplier instanceof Supplier) {
                throw new ApiException('supplier_required', 'A credit purchase needs a supplier.', 422);
            }

            $purchase = Purchase::query()->create([
                'business_id' => $businessId,
                'branch_id' => $data['branch_id'],
                'supplier_id' => $supplier?->id,
                'entry_date' => $data['entry_date'],
                'goods_total' => Amounts::text($goods),
                'transport' => Amounts::text($transport),
                'paid' => Amounts::text($paid),
                'tender' => $data['tender'],
            ]);

            $allocated = BigDecimal::zero();
            $last = count($prepared) - 1;
            foreach ($prepared as $index => [$product, $quantity, $unitCost, $lineTotal]) {
                $share = $index === $last
                    ? $transport->minus($allocated)
                    : $transport->multipliedBy($lineTotal)->dividedBy($goods, 4, RoundingMode::HalfUp);
                $allocated = $allocated->plus($share);
                PurchaseLine::query()->create([
                    'business_id' => $businessId,
                    'purchase_id' => $purchase->id,
                    'product_id' => $product->id,
                    'quantity' => Amounts::text($quantity),
                    'unit_cost' => Amounts::text($unitCost),
                    'line_total' => Amounts::text($lineTotal),
                    'allocated_transport' => Amounts::text($share),
                ]);
                $this->stock->receive($locked[$product->id], $quantity, $lineTotal->plus($share));
            }

            $inventory = $goods->plus($transport);
            $cashOut = $paid->plus($transport);
            $lines = [];
            $lines[] = ['account_id' => Amounts::account($businessId, '1200'), 'debit' => Amounts::text($inventory), 'credit' => '0.0000'];
            if ($cashOut->isPositive()) {
                $lines[] = ['account_id' => Amounts::account($businessId, Amounts::tender($data['tender'])), 'debit' => '0.0000', 'credit' => Amounts::text($cashOut)];
            }
            if ($credit->isPositive()) {
                $lines[] = ['account_id' => Amounts::account($businessId, '2000'), 'debit' => '0.0000', 'credit' => Amounts::text($credit)];
            }

            $entry = $this->engine->post($businessId, $user, (int) $data['branch_id'], $data['entry_date'], $lines, 'Purchase '.$purchase->id, 'purchase', (string) $purchase->id, 'purchase_posted');
            $purchase->update(['journal_entry_id' => $entry->id]);

            if ($supplier instanceof Supplier && $credit->isPositive()) {
                SupplierLedgerEntry::query()->create([
                    'business_id' => $businessId,
                    'supplier_id' => $supplier->id,
                    'debit' => '0.0000',
                    'credit' => Amounts::text($credit),
                    'source_type' => 'purchase',
                    'source_id' => (string) $purchase->id,
                    'entry_date' => $data['entry_date'],
                ]);
            }

            return $purchase->refresh();
        });
    }

    private function supplier(int $businessId, mixed $supplierId): ?Supplier
    {
        if ($supplierId === null || $supplierId === '') {
            return null;
        }
        $supplier = Supplier::query()->where('business_id', $businessId)->find($supplierId);
        if (! $supplier instanceof Supplier) {
            throw new ApiException('supplier_not_found', 'That supplier is not in this business.', 422);
        }

        return $supplier;
    }
}
