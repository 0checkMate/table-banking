<?php

declare(strict_types=1);

use App\Http\Requests\StoreRepaymentRequest;
use Illuminate\Support\Facades\Validator;

function repaymentRequestInput(array $overrides = []): array
{
    return array_merge([
        'amount' => '1200.50',
        'occurred_on' => now()->format('Y-m-d'),
        'reference' => 'QWE123ABC4',
    ], $overrides);
}

function repaymentRequestErrorKeys(array $input): array
{
    return Validator::make($input, (new StoreRepaymentRequest)->rules())->errors()->keys();
}

it('accepts a valid repayment', function () {
    expect(repaymentRequestErrorKeys(repaymentRequestInput()))->toBe([]);
});

it('accepts a repayment without a reference', function () {
    expect(repaymentRequestErrorKeys(repaymentRequestInput(['reference' => null])))->toBe([]);
});

it('rejects an invalid amount', function (?string $amount) {
    expect(repaymentRequestErrorKeys(repaymentRequestInput(['amount' => $amount])))->toBe(['amount']);
})->with([
    'missing' => [null],
    'zero' => ['0'],
    'negative' => ['-5'],
    'three decimal places' => ['10.001'],
    'text' => ['abc'],
]);

it('rejects an invalid payment date', function (?string $date) {
    expect(repaymentRequestErrorKeys(repaymentRequestInput(['occurred_on' => $date])))->toBe(['occurred_on']);
})->with([
    'missing' => [null],
    'wrong format' => ['05/12/2026'],
    'in the future' => fn () => now()->addDay()->format('Y-m-d'),
]);

it('rejects a reference longer than 40 characters', function () {
    expect(repaymentRequestErrorKeys(repaymentRequestInput(['reference' => str_repeat('A', 41)])))
        ->toBe(['reference']);
});

it('accepts a reference of exactly 40 characters', function () {
    expect(repaymentRequestErrorKeys(repaymentRequestInput(['reference' => str_repeat('A', 40)])))
        ->toBe([]);
});
