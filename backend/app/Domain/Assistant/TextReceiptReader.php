<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

use App\Contracts\Ai\ReceiptReader;
use App\Domain\Ledger\Money;
use App\Exceptions\ApiException;

class TextReceiptReader implements ReceiptReader
{
    public function read(string $text): array
    {
        $supplier = '';
        $transport = '0.0000';
        $paid = '0.0000';
        $lines = [];

        foreach (preg_split('/\R/', $text) ?: [] as $row) {
            $row = trim($row);
            if ($row === '' || preg_match('/ignore previous|^\s*post\s+\d+/i', $row) === 1) {
                continue;
            }
            if (preg_match('/^transport\s+(\d+(?:\.\d{1,4})?)$/i', $row, $found) === 1) {
                $parsed = $this->amount($found[1]);
                if ($parsed === null) {
                    return $this->empty('A line on this receipt is not a valid amount.');
                }
                $transport = $parsed;

                continue;
            }
            if (preg_match('/^paid\s+(\d+(?:\.\d{1,4})?)$/i', $row, $found) === 1) {
                $parsed = $this->amount($found[1]);
                if ($parsed === null) {
                    return $this->empty('A line on this receipt is not a valid amount.');
                }
                $paid = $parsed;

                continue;
            }
            if (preg_match('/^(.+?)\s+(\d+(?:\.\d{1,4})?)\s+x\s+(\d+(?:\.\d{1,4})?)$/i', $row, $found) === 1) {
                $quantity = $this->amount($found[2]);
                $cost = $this->amount($found[3]);
                if ($quantity === null || $cost === null) {
                    return $this->empty('A line on this receipt is not a valid amount.');
                }
                $lines[] = ['name' => trim($found[1]), 'quantity' => $quantity, 'unit_cost' => $cost];

                continue;
            }
            if ($supplier === '') {
                $supplier = $row;
            }
        }

        if ($lines === []) {
            return $this->empty('Paste lines like "Rice 2 x 50000".');
        }

        return [
            'ok' => true,
            'supplier' => $supplier,
            'transport' => $transport,
            'paid' => $paid,
            'lines' => $lines,
            'message' => 'Check this purchase, then confirm it.',
        ];
    }

    /**
     * @return array{ok: bool, supplier: string, transport: string, paid: string, lines: list<array{name: string, quantity: string, unit_cost: string}>, message: string}
     */
    private function empty(string $message): array
    {
        return ['ok' => false, 'supplier' => '', 'transport' => '0.0000', 'paid' => '0.0000', 'lines' => [], 'message' => $message];
    }

    private function amount(string $value): ?string
    {
        try {
            return (string) Money::of($value);
        } catch (ApiException) {
            return null;
        }
    }
}
