<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Enums\LoanStatus;
use App\Enums\MemberStatus;
use App\Models\Group;
use App\Models\LedgerEntry;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Member;
use App\Models\User;
use App\Services\Dashboard\DashboardFigures;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->group = Group::factory()->create(['loan_limit_multiplier' => 3]);
    app(CurrentGroup::class)->set($this->group);
    app(PermissionRegistrar::class)->setPermissionsTeamId($this->group->id);

    $this->figures = app(DashboardFigures::class);
});

/**
 * @return array{0: User, 1: Member}
 */
function dashboardFiguresPerson(Group $group, GroupRole $role): array
{
    $user = User::factory()->create();
    $member = Member::factory()->for($group)->create(['user_id' => $user->id]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $user->unsetRelation('roles');
    $user->unsetRelation('permissions');

    return [$user, $member];
}

function dashboardFiguresContribution(Member $member, int $amount): LedgerEntry
{
    return LedgerEntry::create([
        'member_id' => $member->id,
        'type' => LedgerEntryType::Contribution,
        'direction' => LedgerDirection::In,
        'amount' => $amount,
        'reference' => null,
        'occurred_on' => now()->toDateString(),
        'recorded_by' => User::factory()->create()->id,
    ]);
}

function dashboardFiguresLoan(Member $member, LoanStatus $status, int $principal = 100000): Loan
{
    return Loan::factory()->create([
        'member_id' => $member->id,
        'principal' => $principal,
        'status' => $status,
    ]);
}

/** Two requested, one approved, one disbursed and one rejected loan for another member. */
function dashboardFiguresPipeline(Group $group): void
{
    $borrower = Member::factory()->for($group)->create();

    dashboardFiguresLoan($borrower, LoanStatus::Requested);
    dashboardFiguresLoan($borrower, LoanStatus::Requested);
    dashboardFiguresLoan($borrower, LoanStatus::Approved);
    dashboardFiguresLoan($borrower, LoanStatus::Disbursed);
    dashboardFiguresLoan($borrower, LoanStatus::Rejected);
}

it('returns null when no current group is set', function () {
    [$user] = dashboardFiguresPerson($this->group, GroupRole::Admin);

    app(CurrentGroup::class)->forget();

    expect($this->figures->for($user))->toBeNull();
});

it('returns null for a user with no active member in the current group', function () {
    $user = User::factory()->create();
    Member::factory()->for($this->group)->create([
        'user_id' => $user->id,
        'status' => MemberStatus::Exited,
    ]);
    [$active] = dashboardFiguresPerson($this->group, GroupRole::Member);

    expect($this->figures->for($user))->toBeNull()
        ->and($this->figures->for($active))->toBeArray();
});

it('reports the viewer\'s own savings, limit and currency only', function () {
    [$user, $member] = dashboardFiguresPerson($this->group, GroupRole::Member);
    $other = Member::factory()->for($this->group)->create();

    dashboardFiguresContribution($member, 50000);
    dashboardFiguresContribution($member, 30000);
    dashboardFiguresContribution($other, 99999);

    $figures = $this->figures->for($user);

    expect($figures['currency'])->toBe('KES')
        ->and($figures['savings'])->toBe(80000)
        ->and($figures['available_limit'])->toBe(240000);
});

it('lists only the viewer\'s own disbursed loans with the amount still owed', function () {
    [$user, $member] = dashboardFiguresPerson($this->group, GroupRole::Member);
    $other = Member::factory()->for($this->group)->create();

    $own = dashboardFiguresLoan($member, LoanStatus::Disbursed);
    LoanInstallment::factory()->create(['loan_id' => $own->id]);
    dashboardFiguresLoan($member, LoanStatus::Requested);
    dashboardFiguresLoan($member, LoanStatus::Closed);
    dashboardFiguresLoan($other, LoanStatus::Disbursed);

    $figures = $this->figures->for($user);

    expect($figures['loans'])->toHaveCount(1)
        ->and($figures['loans'][0])->toMatchArray([
            'id' => $own->id,
            'principal' => 100000,
            'term_months' => 6,
            'total_remaining' => 18334,
        ]);
});

it('shows the group cash position only to holders of the permission', function (GroupRole $role, ?int $expected) {
    [$user] = dashboardFiguresPerson($this->group, $role);
    $other = Member::factory()->for($this->group)->create();

    dashboardFiguresContribution($other, 100000);
    LedgerEntry::create([
        'member_id' => $other->id,
        'type' => LedgerEntryType::Disbursement,
        'direction' => LedgerDirection::Out,
        'amount' => 30000,
        'reference' => null,
        'occurred_on' => now()->toDateString(),
        'recorded_by' => $user->id,
    ]);

    expect($this->figures->for($user)['cash_position'])->toBe($expected);
})->with([
    'admin' => [GroupRole::Admin, 70000],
    'treasurer' => [GroupRole::Treasurer, 70000],
    'secretary' => [GroupRole::Secretary, null],
    'member' => [GroupRole::Member, null],
]);

it('shows the awaiting decision count only to those who may decide', function (GroupRole $role, ?int $expected) {
    [$user] = dashboardFiguresPerson($this->group, $role);
    dashboardFiguresPipeline($this->group);

    expect($this->figures->for($user)['awaiting_decision'])->toBe($expected);
})->with([
    'admin' => [GroupRole::Admin, 2],
    'treasurer' => [GroupRole::Treasurer, 2],
    'secretary' => [GroupRole::Secretary, 2],
    'member' => [GroupRole::Member, null],
]);

it('shows the awaiting disbursement count only to those who may disburse', function (GroupRole $role, ?int $expected) {
    [$user] = dashboardFiguresPerson($this->group, $role);
    dashboardFiguresPipeline($this->group);

    expect($this->figures->for($user)['awaiting_disbursement'])->toBe($expected);
})->with([
    'admin' => [GroupRole::Admin, null],
    'treasurer' => [GroupRole::Treasurer, 1],
    'secretary' => [GroupRole::Secretary, null],
    'member' => [GroupRole::Member, null],
]);

it('exposes exactly the approved set of figures and nothing else', function () {
    [$user] = dashboardFiguresPerson($this->group, GroupRole::Treasurer);

    $keys = array_keys($this->figures->for($user));
    sort($keys);

    expect($keys)->toBe([
        'available_limit',
        'awaiting_decision',
        'awaiting_disbursement',
        'cash_position',
        'currency',
        'loans',
        'member_id',
        'savings',
    ]);
});
