<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ApprovalDecision;
use App\Models\Loan;
use App\Models\LoanApproval;
use App\Models\Scopes\GroupScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoanApproval>
 */
class LoanApprovalFactory extends Factory
{
    public function definition(): array
    {
        return [
            'loan_id' => Loan::factory(),
            'group_id' => fn (array $attributes) => Loan::withoutGlobalScope(GroupScope::class)
                ->findOrFail($attributes['loan_id'])
                ->group_id,
            'approver_user_id' => User::factory(),
            'decision' => ApprovalDecision::Approved,
            'decided_at' => now(),
        ];
    }
}
