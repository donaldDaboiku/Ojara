<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Money;
use App\Exceptions\ApiException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class Amounts
{
    public static function parse(string $value): BigDecimal
    {
        return Money::of($value)->value();
    }

    public static function signed(string $value): BigDecimal
    {
        if (! preg_match('/^-?\d+(\.\d{1,4})?$/', $value)) {
            throw new ApiException('invalid_amount', 'Amounts must be decimal strings.', 422);
        }

        return BigDecimal::of($value)->toScale(4, RoundingMode::Unnecessary);
    }

    public static function text(BigDecimal $amount): string
    {
        return $amount->toScale(4)->__toString();
    }

    public static function mul(BigDecimal $quantity, BigDecimal $price): string
    {
        return $quantity->multipliedBy($price)->toScale(4, RoundingMode::HalfUp)->__toString();
    }

    public static function account(int $businessId, string $code): int
    {
        $id = Account::query()->where('business_id', $businessId)->where('code', $code)->value('id');
        if ($id === null) {
            throw new ApiException('account_not_found', 'That account is not in this business.', 422);
        }

        return (int) $id;
    }

    public static function tender(string $method): string
    {
        return match ($method) {
            'cash' => '1000',
            'bank' => '1010',
            'pos' => '1020',
            default => throw new ApiException('invalid_tender', 'Choose cash, bank, or POS.', 422),
        };
    }
}
