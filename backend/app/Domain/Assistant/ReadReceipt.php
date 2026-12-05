<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

use App\Contracts\Ai\ReceiptReader;
use App\Domain\Commerce\Amounts;
use App\Domain\Commerce\Models\Product;
use App\Domain\Commerce\Models\Supplier;
use App\Models\User;
use Brick\Math\BigDecimal;

class ReadReceipt
{
    public function __construct(private readonly ReceiptReader $reader, private readonly ProposeMessage $proposals) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(User $user, int $businessId, string $text): array
    {
        $read = $this->reader->read($text);
        if (! $read['ok']) {
            return ['outcome' => 'clarify', 'message' => $read['message']];
        }

        $products = [];
        foreach (Product::query()->get(['id', 'name']) as $product) {
            $products[] = ['id' => $product->id, 'name' => $product->name];
        }
        $suppliers = [];
        foreach (Supplier::query()->get(['id', 'name']) as $supplier) {
            $suppliers[] = ['id' => $supplier->id, 'name' => $supplier->name];
        }

        $supplier = $this->match($read['supplier'], $suppliers);
        if ($supplier === false) {
            return ['outcome' => 'clarify', 'message' => 'Which supplier is this?'];
        }
        $lines = [];
        foreach ($read['lines'] as $line) {
            $product = $this->match($line['name'], $products);
            if ($product === null) {
                return ['outcome' => 'clarify', 'message' => 'Which product is "'.$line['name'].'"?'];
            }
            if ($product === false) {
                return ['outcome' => 'clarify', 'message' => 'More than one product matches "'.$line['name'].'".'];
            }
            $lines[] = [
                'product_id' => $product['id'],
                'quantity' => $line['quantity'],
                'unit_cost' => $line['unit_cost'],
            ];
        }

        $goods = BigDecimal::zero();
        foreach ($lines as $line) {
            $goods = $goods->plus(Amounts::parse(Amounts::mul(Amounts::parse($line['quantity']), Amounts::parse($line['unit_cost']))));
        }
        $paid = Amounts::parse($read['paid']);
        if ($paid->isGreaterThan($goods)) {
            return ['outcome' => 'clarify', 'message' => 'The amount paid is more than the goods.'];
        }
        if ($paid->isLessThan($goods) && $supplier === null) {
            return ['outcome' => 'clarify', 'message' => 'Which supplier is this?'];
        }

        return $this->proposals->store($user, $businessId, 'purchase', [
            'supplier_id' => $supplier === null ? null : $supplier['id'],
            'paid' => $read['paid'],
            'transport' => $read['transport'],
            'tender' => 'cash',
            'lines' => $lines,
        ], $text, $read['message']);
    }

    /**
     * @param  list<array{id: int, name: string}>  $rows
     * @return array{id: int, name: string}|false|null
     */
    private function match(string $label, array $rows): array|false|null
    {
        $label = mb_strtolower($label);
        $found = [];
        foreach ($rows as $row) {
            $name = mb_strtolower($row['name']);
            if ($name !== '' && str_contains($label, $name)) {
                $found[] = $row;
            }
        }
        if ($found === []) {
            return null;
        }
        usort($found, fn (array $left, array $right): int => strlen($right['name']) <=> strlen($left['name']));
        if (count($found) > 1 && strlen($found[0]['name']) === strlen($found[1]['name'])) {
            return false;
        }

        return $found[0];
    }
}
