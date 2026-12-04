<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InterestMethod;
use App\Enums\LoanStatus;
use App\Models\Concerns\BelongsToGroup;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Loan extends Model
{
    use BelongsToGroup;
    use HasFactory;

    protected $attributes = [
        'status' => 'requested',
    ];

    // status, approved_at and disbursed_on are deliberately not fillable:
    // only lifecycle actions may change them.
    protected $fillable = [
        'member_id',
        'principal',
        'interest_method',
        'interest_rate_bps',
        'term_months',
        'requested_on',
        'requested_by',
    ];

    protected function casts(): array
    {
        return [
            'principal' => 'integer',
            'interest_method' => InterestMethod::class,
            'interest_rate_bps' => 'integer',
            'term_months' => 'integer',
            'status' => LoanStatus::class,
            'requested_on' => 'date',
            'approved_at' => 'datetime',
            'disbursed_on' => 'date',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(LoanApproval::class);
    }
}
