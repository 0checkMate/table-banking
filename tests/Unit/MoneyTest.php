<?php

declare(strict_types=1);

use App\Support\Money;

it('converts a decimal string to minor units without floating point', function (string $input, int $expected) {
    expect(Money::fromDecimalString($input)->minorUnits)->toBe($expected);
})->with([
    'two decimals' => ['19.99', 1999],
    'trailing zero' => ['0.10', 10],
    'whole number' => ['1500', 150000],
    'one decimal' => ['1500.5', 150050],
    'zero' => ['0', 0],
    'under one unit' => ['0.05', 5],
    'leading zeros' => ['007.50', 750],
]);

it('rejects malformed amounts', function (string $input) {
    Money::fromDecimalString($input);
})->with([
    'thousands separator' => ['1,500'],
    'three decimals' => ['1.234'],
    'negative' => ['-5'],
    'empty' => [''],
    'leading space' => [' 5'],
    'trailing dot' => ['1.'],
    'no whole part' => ['.5'],
    'exponent' => ['1e3'],
    'trailing newline' => ["5\n"],
    'text' => ['abc'],
])->throws(InvalidArgumentException::class);
