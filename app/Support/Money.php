<?php

namespace App\Support;

use Brick\Math\BigDecimal;

class Money
{
    private const SCALE = 4;

    private const PATTERN = '/^[0-9]{1,15}(\.[0-9]{1,4})?$/D';

    public static function parse(string $input): ?BigDecimal
    {
        $normalized = str_replace(',', '.', trim($input));

        if (preg_match(self::PATTERN, $normalized) !== 1) {
            return null;
        }

        $amount = BigDecimal::of($normalized);

        return $amount->isPositive() ? $amount : null;
    }

    public static function store(BigDecimal $amount): string
    {
        return (string) $amount->toScale(self::SCALE);
    }
}
