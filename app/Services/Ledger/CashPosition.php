<?php

declare(strict_types=1);

namespace App\Services\Ledger;

use App\Enums\LedgerDirection;
use App\Models\LedgerEntry;

/**
 * Group cash position: ledger inflows minus outflows (decision 11).
 * Derived from the ledger on every call and never stored. GroupScope confines
 * the query to the current group and fails closed when none is set.
 */
final class CashPosition
{
    public function balance(): int
    {
        $in = (int) LedgerEntry::query()->where('direction', LedgerDirection::In)->sum('amount');
        $out = (int) LedgerEntry::query()->where('direction', LedgerDirection::Out)->sum('amount');

        return $in - $out;
    }
}
