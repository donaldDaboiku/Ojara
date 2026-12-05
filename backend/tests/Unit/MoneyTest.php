<?php

use App\Domain\Ledger\Money;
use App\Exceptions\ApiException;

it('keeps money at four decimal places', function () {
    expect((string) Money::of('10.5'))->toBe('10.5000')
        ->and(Money::format('1.2'))->toBe('1.2000')
        ->and(fn () => Money::of('10.12345'))->toThrow(ApiException::class)
        ->and(fn () => Money::of('-1.0000'))->toThrow(ApiException::class);
});
