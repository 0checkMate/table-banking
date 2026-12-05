<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToGroup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class RepaymentAllocation extends Model
{
    use BelongsToGroup;

    public const UPDATED_AT = null;

    protected $fillable = [
        'ledger_entry_id',
        'loan_installment_id',
        'interest_paid',
        'principal_paid',
    ];

    protected function casts(): array
    {
        return [
            'interest_paid' => 'integer',
            'principal_paid' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Repayment allocations are append-only; record a reversal instead.'));
        static::deleting(fn () => throw new LogicException('Repayment allocations are append-only; record a reversal instead.'));
    }

    public function ledgerEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerEntry::class);
    }

    public function installment(): BelongsTo
    {
        return $this->belongsTo(LoanInstallment::class, 'loan_installment_id');
    }
}
