<?php

use App\Support\Money;
use Brick\Math\BigDecimal;

covers(Money::class);

it('accepts a valid amount and returns its decimal value', function (string $input, string $expected) {
    $parsed = Money::parse($input);

    expect($parsed)->toBeInstanceOf(BigDecimal::class);
    expect($parsed->isEqualTo(BigDecimal::of($expected)))->toBeTrue();
})->with([
    'decimal comma' => ['7,8', '7.8'],
    'decimal point' => ['7.8', '7.8'],
    'trailing zero' => ['7,80', '7.8'],
    'four decimals' => ['19.4425', '19.4425'],
    'smallest unit' => ['0.0001', '0.0001'],
    'whole number' => ['30000', '30000'],
    'surrounding spaces' => [' 7.8 ', '7.8'],
    'fifteen integer digits' => ['999999999999999', '999999999999999'],
]);

it('rejects an invalid amount', function (string $input) {
    expect(Money::parse($input))->toBeNull();
})->with([
    'five decimals' => '1.00001',
    'zero' => '0',
    'zero with decimals' => '0.0000',
    'negative' => '-1',
    'exponent' => '1e5',
    'empty' => '',
    'blank' => '   ',
    'space as thousands separator' => '1 000',
    'sixteen integer digits' => '1234567890123456',
    'two separators' => '1.2.3',
    'thousands comma' => '1,000.5',
    'no leading digits' => '.5',
    'no trailing digits' => '5.',
    'explicit plus' => '+5',
]);

it('stores an amount at scale four', function (string $input, string $expected) {
    expect(Money::store(BigDecimal::of($input)))->toBe($expected);
})->with([
    'seven point eight' => ['7.8', '7.8000'],
    'whole' => ['30000', '30000.0000'],
    'four decimals' => ['19.4425', '19.4425'],
    'result of the decimal case' => ['80.5575', '80.5575'],
]);
