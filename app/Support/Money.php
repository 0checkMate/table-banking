<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

final readonly class Money
{
    private function __construct(public int $minorUnits) {}

    public static function fromDecimalString(string $value): self
    {
        if (preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/D', $value, $parts) !== 1) {
            throw new InvalidArgumentException('Amount must be a number with at most two decimal places.');
        }

        $fraction = str_pad($parts[2] ?? '', 2, '0');

        return new self((int) ($parts[1].$fraction));
    }

    public static function format(int $minorUnits): string
    {
        if ($minorUnits < 0) {
            throw new InvalidArgumentException('Amount must not be negative.');
        }

        $whole = (string) intdiv($minorUnits, 100);
        $fraction = str_pad((string) ($minorUnits % 100), 2, '0', STR_PAD_LEFT);

        return preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole).'.'.$fraction;
    }
}
