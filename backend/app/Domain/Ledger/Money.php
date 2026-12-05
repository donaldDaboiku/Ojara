<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

use App\Exceptions\ApiException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class Money
{
    private function __construct(private readonly BigDecimal $amount) {}

    public static function of(string $value): self
    {
        if (! preg_match('/^\d+(\.\d{1,4})?$/', $value)) {
            throw new ApiException('invalid_amount', 'Amounts must be decimal strings.', 422);
        }

        return new self(BigDecimal::of($value)->toScale(4, RoundingMode::Unnecessary));
    }

    public static function format(string $value): string
    {
        return BigDecimal::of($value)->toScale(4)->__toString();
    }

    public function value(): BigDecimal
    {
        return $this->amount;
    }

    public function __toString(): string
    {
        return $this->amount->__toString();
    }
}
