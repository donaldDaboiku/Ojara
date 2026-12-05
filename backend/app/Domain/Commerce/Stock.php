<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Commerce\Models\Product;
use App\Domain\Commerce\Models\StockBalance;
use App\Exceptions\ApiException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class Stock
{
    /**
     * @param  list<int>  $productIds
     * @return array<int, StockBalance>
     */
    public function lockMany(int $businessId, int $branchId, array $productIds): array
    {
        $locked = [];
        $ids = array_values(array_unique($productIds));
        sort($ids);
        $owned = Product::query()->where('business_id', $businessId)->whereIn('id', $ids)->count();
        if ($owned !== count($ids)) {
            throw new ApiException('product_not_found', 'That product is not in this business.', 422);
        }

        foreach ($ids as $productId) {
            $row = StockBalance::query()->firstOrCreate(
                ['business_id' => $businessId, 'branch_id' => $branchId, 'product_id' => $productId],
                ['quantity' => '0.0000', 'average_cost' => '0.0000', 'is_negative' => false],
            );
            $fresh = StockBalance::query()->whereKey($row->id)->lockForUpdate()->first();
            if ($fresh instanceof StockBalance) {
                $locked[$productId] = $fresh;
            }
        }

        return $locked;
    }

    public function unitCost(StockBalance $row, Product $product): BigDecimal
    {
        $quantity = Amounts::signed((string) $row->quantity);
        $average = Amounts::parse((string) $row->average_cost);
        if ($quantity->isPositive() && $average->isPositive()) {
            return $average;
        }

        return Amounts::parse((string) $product->unit_cost);
    }

    public function issue(StockBalance $row, BigDecimal $quantity, bool $allowNegative): void
    {
        $next = Amounts::signed((string) $row->quantity)->minus($quantity);
        if ($next->isNegative() && ! $allowNegative) {
            throw new ApiException('insufficient_stock', 'There is not enough stock. Negative stock is turned off for this business.', 422);
        }

        $row->update([
            'quantity' => Amounts::text($next),
            'is_negative' => $next->isNegative(),
        ]);
    }

    public function receive(StockBalance $row, BigDecimal $quantity, BigDecimal $totalCost): void
    {
        $oldQuantity = Amounts::signed((string) $row->quantity);
        $oldAverage = Amounts::parse((string) $row->average_cost);
        $newQuantity = $oldQuantity->plus($quantity);

        if ($oldQuantity->isPositive() && $newQuantity->isPositive()) {
            $value = $oldQuantity->multipliedBy($oldAverage)->plus($totalCost);
            $average = $value->dividedBy($newQuantity, 4, RoundingMode::HalfUp);
        } else {
            $average = $totalCost->dividedBy($quantity, 4, RoundingMode::HalfUp);
        }

        $row->update([
            'quantity' => Amounts::text($newQuantity),
            'average_cost' => Amounts::text($average),
            'is_negative' => $newQuantity->isNegative(),
        ]);
    }
}
