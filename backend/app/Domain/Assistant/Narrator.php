<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

class Narrator
{
    /**
     * @param  array<string, mixed>  $source
     */
    public function phrase(array $source): string
    {
        $labels = [
            'sales' => 'Sales',
            'gross_profit' => 'Gross profit',
            'net_profit' => 'Net profit',
            'control' => 'The control account is',
            'subledger' => 'The list is',
        ];
        $parts = [];
        foreach ($labels as $key => $label) {
            $value = $source[$key] ?? null;
            if (is_string($value)) {
                $parts[] = $label.' '.$value;
            }
        }
        $items = $source['items'] ?? null;
        if (is_array($items)) {
            foreach ($items as $item) {
                if (is_array($item) && is_string($item['name'] ?? null) && is_string($item['quantity'] ?? null)) {
                    $parts[] = $item['name'].' '.$item['quantity'];
                }
            }
        }

        $text = $parts === [] ? 'There is nothing to report.' : implode('. ', $parts).'.';
        if (! Grounding::holds($text, $source)) {
            return 'There is nothing to report.';
        }

        return $text;
    }
}
