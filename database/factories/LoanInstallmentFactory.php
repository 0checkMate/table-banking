<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Loan;
use App\Models\LoanInstallment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoanInstallment>
 */
class LoanInstallmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'loan_id' => Loan::factory(),
            // Keep the tenant key consistent with the loan; bypass the fail-closed scope.
            'group_id' => fn (array $attributes) => Loan::withoutGlobalScopes()
                ->findOrFail($attributes['loan_id'])->group_id,
            'sequence' => 1,
            'due_on' => now()->addMonth()->toDateString(),
            'principal_due' => 16667,
            'interest_due' => 1667,
        ];
    }
}
