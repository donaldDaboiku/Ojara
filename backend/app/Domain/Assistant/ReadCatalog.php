<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

use App\Domain\Commerce\Books;
use App\Domain\Tenancy\Models\Branch;
use App\Exceptions\ApiException;

class ReadCatalog
{
    public function __construct(private readonly Books $books) {}

    /**
     * @return array<string, mixed>
     */
    public function read(string $tool): array
    {
        return match ($tool) {
            'profit' => $this->books->profit(),
            'receivables' => $this->books->receivables(),
            'payables' => $this->books->payables(),
            'low_stock' => ['items' => $this->lowStock()],
            default => throw new ApiException('tool_not_allowed', 'The assistant cannot do that.', 422),
        };
    }

    /**
     * @return list<array{name: string, quantity: string}>
     */
    private function lowStock(): array
    {
        $branchId = Branch::query()->where('is_default', true)->value('id');
        if ($branchId === null) {
            return [];
        }
        $rows = [];
        foreach ($this->books->lowStock((int) $branchId) as $row) {
            $rows[] = ['name' => $row['name'], 'quantity' => $row['quantity']];
        }

        return $rows;
    }
}
