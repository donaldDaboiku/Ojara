<?php

declare(strict_types=1);

namespace App\Contracts\Ai;

interface IntentExtractor
{
    /**
     * @param  list<array{id: int, name: string, sell_price: string}>  $products
     * @param  list<array{id: int, name: string}>  $customers
     * @return array{outcome: string, message: string, report?: string, kind?: string, payload?: array<string, mixed>}
     */
    public function extract(string $text, array $products, array $customers): array;
}
