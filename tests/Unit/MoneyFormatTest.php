<?php

use App\Support\Money;

it('formats minor units as a grouped decimal string', function (int $minor, string $expected) {
    expect(Money::format($minor))->toBe($expected);
})->with([
    'zero' => [0, '0.00'],
    'cents only' => [5, '0.05'],
    'thousands' => [120000, '1,200.00'],
    'millions' => [123456789, '1,234,567.89'],
]);

it('rejects a negative amount', function () {
    expect(fn () => Money::format(-1))->toThrow(InvalidArgumentException::class);
});
