<?php

declare(strict_types=1);

namespace App\Contracts\Ai;

interface ReceiptReader
{
    /**
     * Read pasted receipt text. A photo is not accepted here.
     *
     * @return array{ok: bool, supplier: string, transport: string, paid: string, lines: list<array{name: string, quantity: string, unit_cost: string}>, message: string}
     */
    public function read(string $text): array;
}
