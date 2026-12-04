<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;

final class PositiveMoneyAmount implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        try {
            $positive = Money::fromDecimalString($value)->minorUnits > 0;
        } catch (InvalidArgumentException) {
            $fail('The :attribute must be a number with at most two decimal places.');

            return;
        }

        if (! $positive) {
            $fail('The :attribute must be greater than zero.');
        }
    }
}
