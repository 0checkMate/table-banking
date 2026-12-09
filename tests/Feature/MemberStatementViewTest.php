<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Enums\LoanStatus;
use App\Models\Group;
use App\Models\LedgerEntry;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

function memberStatementViewPerson(Group $group, GroupRole $role): array
{
    $user = User::factory()->create();
    $member = Member::factory()->for($group)->create(['user_id' => $user->id]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $user->unsetRelation('roles')->unsetRelation('permissions');

    return [$user, $member];
}

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->group = Group::factory()->create();
    $this->target = Member::factory()->for($this->group)->create(['name' => 'Target Person']);
});

it('renders the member name and the ledger entries', function () {
    [$viewer] = memberStatementViewPerson($this->group, GroupRole::Admin);

    app(CurrentGroup::class)->set($this->group);
    LedgerEntry::create([
        'member_id' => $this->target->id,
        'type' => 'contribution',
        'direction' => 'in',
        'amount' => 250000,
        'reference' => 'MP-VIEW1',
        'occurred_on' => '2026-12-02',
        'recorded_by' => $viewer->id,
    ]);
    app(CurrentGroup::class)->forget();

    $this->actingAs($viewer)
        ->get(route('members.statement', $this->target))
        ->assertOk()
        ->assertSee('data-figure="member-name">Target Person</span>', false)
        ->assertSee('data-figure="entry-amount">2,500.00</td>', false)
        ->assertSee('MP-VIEW1')
        ->assertSee('Contribution')
        ->assertSee('2026-12-02');
});

it('shows explanatory text when there are no entries and no loans', function () {
    [$viewer] = memberStatementViewPerson($this->group, GroupRole::Admin);

    $this->actingAs($viewer)
        ->get(route('members.statement', $this->target))
        ->assertOk()
        ->assertSee('No ledger entries yet.')
        ->assertSee('No loans yet.');
});

it('shows the amount still owed according to the loan status', function (string $status, string $expected) {
    [$viewer] = memberStatementViewPerson($this->group, GroupRole::Admin);
    $loan = Loan::factory()->create([
        'member_id' => $this->target->id,
        'status' => LoanStatus::from($status),
    ]);

    if ($status === 'disbursed') {
        LoanInstallment::factory()->create(['loan_id' => $loan->id, 'sequence' => 1]);
    }

    $this->actingAs($viewer)
        ->get(route('members.statement', $this->target))
        ->assertOk()
        ->assertSee('data-figure="loan-owed">'.$expected.'</td>', false);
})->with([
    'disbursed' => ['disbursed', '183.34'],
    'closed' => ['closed', '0.00'],
    'requested' => ['requested', '—'],
]);

it('shows a statement link on every row of the members list to an admin', function () {
    [$admin, $own] = memberStatementViewPerson($this->group, GroupRole::Admin);

    $this->actingAs($admin)
        ->get(route('members.index'))
        ->assertOk()
        ->assertSee('href="'.route('members.statement', $this->target).'"', false)
        ->assertSee('href="'.route('members.statement', $own).'"', false);
});

it('shows a secretary only the link to their own statement', function () {
    [$secretary, $own] = memberStatementViewPerson($this->group, GroupRole::Secretary);

    $this->actingAs($secretary)
        ->get(route('members.index'))
        ->assertOk()
        ->assertSee('href="'.route('members.edit', $this->target).'"', false)
        ->assertSee('href="'.route('members.statement', $own).'"', false)
        ->assertDontSee('href="'.route('members.statement', $this->target).'"', false);
});
