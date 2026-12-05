<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Commerce\Models\Product;
use App\Domain\Commerce\Models\Stocktake;
use App\Domain\Ledger\PostingEngine;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\BusinessSetting;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RecordStocktake
{
    public function __construct(private readonly PostingEngine $engine, private readonly Stock $stock) {}

    /**
     * @param  array{branch_id: int, product_id: int, entry_date: string, counted: string}  $data
     */
    public function handle(User $user, int $businessId, array $data): Stocktake
    {
        return DB::transaction(function () use ($user, $businessId, $data): Stocktake {
            if (! Branch::query()->where('business_id', $businessId)->whereKey($data['branch_id'])->exists()) {
                throw new ApiException('branch_not_found', 'The branch is not in this business.', 422);
            }
            $product = Product::query()->where('business_id', $businessId)->find($data['product_id']);
            if (! $product instanceof Product) {
                throw new ApiException('product_not_found', 'That product is not in this business.', 422);
            }

            $counted = Amounts::signed((string) $data['counted']);
            $allow = (bool) BusinessSetting::query()->where('business_id', $businessId)->value('allow_negative_stock');
            if ($counted->isNegative() && ! $allow) {
                throw new ApiException('insufficient_stock', 'A count cannot go below zero while negative stock is off.', 422);
            }

            $locked = $this->stock->lockMany($businessId, (int) $data['branch_id'], [$product->id]);
            $row = $locked[$product->id];
            $previous = Amounts::signed((string) $row->quantity);
            $delta = $counted->minus($previous);
            $unit = $this->stock->unitCost($row, $product);
            if (! $unit->isPositive()) {
                $unit = Amounts::parse((string) $product->unit_cost);
            }

            $row->update([
                'quantity' => Amounts::text($counted),
                'is_negative' => $counted->isNegative(),
                'average_cost' => $previous->isPositive() ? $row->average_cost : Amounts::text($unit),
            ]);

            $stocktake = Stocktake::query()->create([
                'business_id' => $businessId,
                'branch_id' => $data['branch_id'],
                'product_id' => $product->id,
                'entry_date' => $data['entry_date'],
                'counted' => Amounts::text($counted),
                'previous' => Amounts::text($previous),
            ]);

            if (! $delta->isZero() && $unit->isPositive()) {
                $value = Amounts::parse(Amounts::mul($delta->abs(), $unit));
                $loss = $delta->isNegative();
                $entry = $this->engine->post($businessId, $user, (int) $data['branch_id'], $data['entry_date'], [
                    ['account_id' => Amounts::account($businessId, $loss ? '5100' : '1200'), 'debit' => Amounts::text($value), 'credit' => '0.0000'],
                    ['account_id' => Amounts::account($businessId, $loss ? '1200' : '5100'), 'debit' => '0.0000', 'credit' => Amounts::text($value)],
                ], 'Stock count '.$stocktake->id, 'stocktake', (string) $stocktake->id, 'stocktake_posted');
                $stocktake->update(['journal_entry_id' => $entry->id]);
            }

            return $stocktake->refresh();
        });
    }
}
