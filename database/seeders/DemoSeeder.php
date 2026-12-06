<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Ledger\RecordContribution;
use App\Actions\Loans\DecideLoan;
use App\Actions\Loans\DisburseLoan;
use App\Actions\Loans\RecordRepayment;
use App\Actions\Loans\RequestLoan;
use App\Enums\ApprovalDecision;
use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\Loan;
use App\Models\Member;
use App\Models\User;
use App\Services\Loans\LoanBalance;
use App\Support\CurrentGroup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Synthetic demonstration data. Every record is created through the same
 * actions the application uses, so the data can never show a state the
 * application cannot produce.
 */
final class DemoSeeder extends Seeder
{
    private const GROUP_NAME = 'Demo Chama';

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('The demo seeder cannot run in production.');
        }

        if (Group::query()->where('name', self::GROUP_NAME)->exists()) {
            throw new RuntimeException('Demo data already exists.');
        }

        $currentGroup = app(CurrentGroup::class);

        try {
            DB::transaction(function () use ($currentGroup): void {
                $group = Group::factory()->create(['name' => self::GROUP_NAME]);

                $currentGroup->set($group);
                app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);

                $this->seedGroup($group);
            });
        } finally {
            $currentGroup->forget();
            app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        }
    }

    private function seedGroup(Group $group): void
    {
        [$admin] = $this->person($group, 'Demo Admin', 'admin@demo.test', GroupRole::Admin);
        [$treasurer] = $this->person($group, 'Demo Treasurer', 'treasurer@demo.test', GroupRole::Treasurer);
        [$secretary] = $this->person($group, 'Demo Secretary', 'secretary@demo.test', GroupRole::Secretary);
        [$memberUser, $member] = $this->person($group, 'Demo Member', 'member@demo.test', GroupRole::Member);
        [$memberTwoUser, $memberTwo] = $this->person($group, 'Demo Member Two', 'member2@demo.test', GroupRole::Member);

        // Savings: two contributions of 10,000.00 per person, recorded by the treasurer.
        $contribute = app(RecordContribution::class);
        $everyone = [
            [$admin, Member::query()->where('user_id', $admin->id)->firstOrFail()],
            [$treasurer, Member::query()->where('user_id', $treasurer->id)->firstOrFail()],
            [$secretary, Member::query()->where('user_id', $secretary->id)->firstOrFail()],
            [$memberUser, $member],
            [$memberTwoUser, $memberTwo],
        ];

        foreach ($everyone as $index => [, $contributor]) {
            $contribute->handle($contributor, 1_000_000, now()->subMonths(2), $treasurer, sprintf('DEMO-C-%d-1', $index + 1));
            $contribute->handle($contributor, 1_000_000, now()->subMonth(), $treasurer, sprintf('DEMO-C-%d-2', $index + 1));
        }

        $request = app(RequestLoan::class);
        $disburse = app(DisburseLoan::class);
        $repay = app(RecordRepayment::class);

        // 1. Closed: Demo Member, 5,000.00 over 1 month, repaid in two payments.
        $loan = $request->handle($member, 500_000, 1, $memberUser);
        $loan = $this->approve($loan, [$admin, $secretary]);
        $loan = $disburse->handle($loan, $treasurer);
        $repay->handle($loan, 200_000, now(), $admin, 'DEMO-R-001');
        $remaining = app(LoanBalance::class)->for($loan)['total_remaining'];
        $repay->handle($loan, $remaining, now(), $admin, 'DEMO-R-002');

        // 2. Disbursed with a partial repayment: Demo Member Two, 4,000.00 over 2 months.
        $loan = $request->handle($memberTwo, 400_000, 2, $memberTwoUser);
        $loan = $this->approve($loan, [$admin, $secretary]);
        $loan = $disburse->handle($loan, $treasurer);
        $repay->handle($loan, 100_000, now(), $treasurer, 'DEMO-R-003');

        // 3. Approved, awaiting disbursement: Demo Member, 3,000.00 over 3 months.
        $loan = $request->handle($member, 300_000, 3, $memberUser);
        $this->approve($loan, [$admin, $secretary]);

        // 4. Requested with one of two approvals: Demo Member Two, 2,000.00 over 2 months.
        $loan = $request->handle($memberTwo, 200_000, 2, $memberTwoUser);
        $this->approve($loan, [$admin]);
    }

    /**
     * @return array{0: User, 1: Member}
     */
    private function person(Group $group, string $name, string $email, GroupRole $role): array
    {
        $user = User::factory()->create(['name' => $name, 'email' => $email]);
        $member = Member::factory()->for($group)->create(['user_id' => $user->id, 'name' => $name]);

        $user->assignRole($role->value);
        $user->unsetRelation('roles');
        $user->unsetRelation('permissions');

        return [$user, $member];
    }

    /**
     * @param  array<int, User>  $voters
     */
    private function approve(Loan $loan, array $voters): Loan
    {
        $decide = app(DecideLoan::class);

        foreach ($voters as $voter) {
            $loan = $decide->handle($loan, $voter, ApprovalDecision::Approved);
        }

        return $loan;
    }
}
