<?php

declare(strict_types=1);

use App\Support\PhoneNumberNormaliser;

it('normalises a valid number to E.164', function (string $input, string $expected) {
    expect((new PhoneNumberNormaliser)->normalise($input))->toBe($expected);
})->with([
    'national with spaces' => ['0712 345 678', '+254712345678'],
    'national compact' => ['0712345678', '+254712345678'],
    'international with plus' => ['+254712345678', '+254712345678'],
    'international without plus' => ['254712345678', '+254712345678'],
    'hyphens and padding' => ['  0712-345-678 ', '+254712345678'],
    'foreign number kept' => ['+12015550123', '+12015550123'],
]);

it('returns null for an invalid number', function (string $input) {
    expect((new PhoneNumberNormaliser)->normalise($input))->toBeNull();
})->with([
    'letters' => ['abc'],
    'empty' => [''],
    'whitespace only' => ['   '],
    'too short' => ['0712 345'],
    'too long' => ['07123456789'],
]);
