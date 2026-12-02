<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToGroup;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoanInstallment extends Model
{
    use BelongsToGroup;
    use HasFactory;

    protected $fillable = [
        'loan_id',
        'sequence',
        'due_on',
        'principal_due',
        'interest_due',
    ];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'due_on' => 'date',
            'principal_due' => 'integer',
            'interest_due' => 'integer',
        ];
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }
}
