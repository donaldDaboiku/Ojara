<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

use App\Contracts\Ai\IntentExtractor;
use App\Domain\Ledger\Money;
use App\Exceptions\ApiException;

class RuleIntentExtractor implements IntentExtractor
{
    public function extract(string $text, array $products, array $customers): array
    {
        $plain = strtolower(trim($text));
        $report = $this->report($plain);
        if ($report !== null) {
            return ['outcome' => 'report', 'report' => $report, 'message' => 'Here is what the books say.'];
        }

        $expense = $this->expense($plain);
        if ($expense !== null) {
            return $expense;
        }

        $sale = $this->sale($plain, $products, $customers);
        if ($sale !== null) {
            return $sale;
        }

        return ['outcome' => 'clarify', 'message' => 'Say the expense or the sale, with the amount. You can also ask about profit, what customers owe, or what is running low.'];
    }

    private function report(string $text): ?string
    {
        if (str_contains($text, 'profit')) {
            return 'profit';
        }
        if (str_contains($text, 'customer') && str_contains($text, 'owe')) {
            return 'receivables';
        }
        if (str_contains($text, 'supplier') && str_contains($text, 'owe')) {
            return 'payables';
        }
        if (str_contains($text, 'running low') || str_contains($text, 'low stock')) {
            return 'low_stock';
        }

        return null;
    }

    /**
     * @return array{outcome: string, message: string, kind?: string, payload?: array<string, mixed>}|null
     */
    private function expense(string $text): ?array
    {
        $code = match (true) {
            str_contains($text, 'transport'), str_contains($text, 'loading') => '6000',
            str_contains($text, 'rent') => '6100',
            str_contains($text, 'salary'), str_contains($text, 'salaries'), str_contains($text, 'wage') => '6200',
            str_contains($text, 'power'), str_contains($text, 'diesel'), str_contains($text, 'fuel') => '6300',
            str_contains($text, 'airtime'), str_contains($text, 'data') => '6400',
            str_contains($text, 'expense') => '6900',
            default => null,
        };
        if ($code === null) {
            return null;
        }

        $amount = $this->firstNumber($text);
        if ($amount === null) {
            return ['outcome' => 'clarify', 'message' => 'How much was it, and was it cash, bank, or POS?'];
        }

        return [
            'outcome' => 'proposal',
            'kind' => 'expense',
            'message' => 'Check this expense, then confirm it.',
            'payload' => [
                'account_code' => $code,
                'amount' => $amount,
                'tender' => $this->tender($text),
            ],
        ];
    }

    /**
     * @param  list<array{id: int, name: string, sell_price: string}>  $products
     * @param  list<array{id: int, name: string}>  $customers
     * @return array{outcome: string, message: string, kind?: string, payload?: array<string, mixed>}|null
     */
    private function sale(string $text, array $products, array $customers): ?array
    {
        if (! str_contains($text, 'sell') && ! str_contains($text, 'sold')) {
            return null;
        }

        $product = $this->match($text, $products);
        if (! is_array($product)) {
            return ['outcome' => 'clarify', 'message' => 'Which product was sold?'];
        }

        $price = $this->after($text, ['at', 'for']) ?? $this->money((string) $product['sell_price']);
        $paid = $this->after($text, ['paid']);
        if ($price === null || $paid === null) {
            return ['outcome' => 'clarify', 'message' => 'Say the price and how much was paid.'];
        }

        $first = $this->firstNumber($text);
        $quantity = ($first !== null && $first !== $price && $first !== $paid) ? $first : '1.0000';
        $customer = $this->match($text, $customers);
        if ($customer === false) {
            return ['outcome' => 'clarify', 'message' => 'Which customer was that?'];
        }

        return [
            'outcome' => 'proposal',
            'kind' => 'sale',
            'message' => 'Check this sale, then confirm it.',
            'payload' => [
                'product_id' => $product['id'],
                'quantity' => $quantity,
                'unit_price' => $price,
                'paid' => $paid,
                'tender' => $this->tender($text),
                'customer_id' => is_array($customer) ? $customer['id'] : null,
            ],
        ];
    }

    /**
     * @param  list<array{id: int, name: string, sell_price?: string}>  $rows
     * @return array{id: int, name: string, sell_price?: string}|false|null
     */
    private function match(string $text, array $rows): array|false|null
    {
        $found = [];
        foreach ($rows as $row) {
            $name = strtolower($row['name']);
            if ($name !== '' && str_contains($text, $name)) {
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

    private function tender(string $text): string
    {
        if (str_contains($text, 'bank') || str_contains($text, 'transfer')) {
            return 'bank';
        }
        if (str_contains($text, 'pos')) {
            return 'pos';
        }

        return 'cash';
    }

    private function firstNumber(string $text): ?string
    {
        if (preg_match('/\d+(?:\.\d+)?/', $text, $match) !== 1) {
            return null;
        }

        return $this->money($match[0]);
    }

    /**
     * @param  list<string>  $words
     */
    private function after(string $text, array $words): ?string
    {
        foreach ($words as $word) {
            $pattern = '/\b'.preg_quote($word, '/').'\s+(\d+(?:\.\d+)?)/';
            if (preg_match($pattern, $text, $match) === 1) {
                return $this->money($match[1]);
            }
        }

        return null;
    }

    private function money(string $raw): ?string
    {
        try {
            return (string) Money::of($raw);
        } catch (ApiException) {
            return null;
        }
    }
}
