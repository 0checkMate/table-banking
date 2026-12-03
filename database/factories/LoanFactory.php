<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\InterestMethod;
use App\Models\Loan;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Loan>
 */
class LoanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'member_id' => Member::factory(),
            // Keep the tenant key consistent with the member; bypass the fail-closed scope.
            'group_id' => fn (array $attributes) => Member::withoutGlobalScopes()
                ->findOrFail($attributes['member_id'])->group_id,
            'principal' => 100000,
            'interest_method' => InterestMethod::Flat,
            'interest_rate_bps' => 1000,
            'term_months' => 6,
            'requested_on' => now()->toDateString(),
            'requested_by' => User::factory(),
        ];
    }
}
