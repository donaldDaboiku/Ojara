<?php

use App\Domain\Assistant\Grounding;
use App\Domain\Assistant\Narrator;
use App\Domain\Assistant\RuleIntentExtractor;

it('matches the assistant golden set', function () {
    $rows = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/assistant-golden.json'), true);
    $extractor = new RuleIntentExtractor;
    $products = [
        ['id' => 4, 'name' => 'Rice', 'sell_price' => '45000.0000'],
        ['id' => 5, 'name' => 'Soap', 'sell_price' => '500.0000'],
    ];

    expect($rows)->toBeArray();
    foreach ($rows as $row) {
        $result = $extractor->extract($row['text'], $products, []);
        expect($result['outcome'])->toBe($row['outcome']);
        if (isset($row['kind'])) {
            expect($result['kind'])->toBe($row['kind']);
        }
        if (isset($row['report'])) {
            expect($result['report'])->toBe($row['report']);
        }
        foreach (['account_code', 'amount', 'tender', 'product_id', 'quantity', 'paid'] as $field) {
            if (isset($row[$field])) {
                expect($result['payload'][$field] ?? null)->toBe($row[$field]);
            }
        }
    }
});

it('discards a report sentence that adds a number', function () {
    $source = ['sales' => '45000.0000', 'gross_profit' => '9000.0000', 'net_profit' => '7500.0000'];
    $narrator = new Narrator;

    expect(Grounding::holds($narrator->phrase($source), $source))->toBeTrue()
        ->and(Grounding::holds('Gross profit 9000.0000 and a bonus 12345.0000', $source))->toBeFalse()
        ->and($narrator->phrase($source))->toContain('45000.0000')->toContain('7500.0000');
});
