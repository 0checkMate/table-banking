<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Models\Group;
use App\Models\LedgerEntry;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function dashboardPageUser(GroupRole $role, int $contributed): User
{
    $group = Group::factory()->create();
    $user = User::factory()->create();
    $member = Member::factory()->for($group)->create(['user_id' => $user->id]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $user->unsetRelation('roles');
    $user->unsetRelation('permissions');

    app(CurrentGroup::class)->set($group);
    LedgerEntry::create([
        'member_id' => $member->id,
        'type' => LedgerEntryType::Contribution,
        'direction' => LedgerDirection::In,
        'amount' => $contributed,
        'reference' => null,
        'occurred_on' => now()->toDateString(),
        'recorded_by' => $user->id,
    ]);
    app(CurrentGroup::class)->forget();

    return $user;
}

it('passes the figures to the dashboard for a group member', function () {
    $user = dashboardPageUser(GroupRole::Member, 10000);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertViewHas('figures')
        ->assertViewHas('figures', fn ($figures) => is_array($figures) && $figures['savings'] === 10000);
});

it('passes null figures and keeps the create-group block for a user with no group', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('You are not a member of any group yet.')
        ->assertViewHas('figures')
        ->assertViewHas('figures', fn ($figures) => $figures === null);
});

it('redirects a guest from the dashboard to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

/**
 * @return array{0: User, 1: Group, 2: Member}
 */
function dashboardPageViewer(GroupRole $role): array
{
    $group = Group::factory()->create();
    $user = User::factory()->create();
    $member = Member::factory()->for($group)->create(['user_id' => $user->id]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $user->unsetRelation('roles');
    $user->unsetRelation('permissions');

    app(CurrentGroup::class)->set($group);
    LedgerEntry::create([
        'member_id' => $member->id,
        'type' => LedgerEntryType::Contribution,
        'direction' => LedgerDirection::In,
        'amount' => 10000,
        'reference' => null,
        'occurred_on' => now()->toDateString(),
        'recorded_by' => $user->id,
    ]);
    app(CurrentGroup::class)->forget();

    return [$user, $group, $member];
}

/** Three requested and two approved loans for another member. */
function dashboardPagePipeline(Group $group): void
{
    $borrower = Member::factory()->for($group)->create();

    foreach ([
        \App\Enums\LoanStatus::Requested,
        \App\Enums\LoanStatus::Requested,
        \App\Enums\LoanStatus::Requested,
        \App\Enums\LoanStatus::Approved,
        \App\Enums\LoanStatus::Approved,
    ] as $status) {
        \App\Models\Loan::factory()->create([
            'member_id' => $borrower->id,
            'status' => $status,
        ]);
    }
}

it('shows every role its own savings and available limit', function (GroupRole $role) {
    [$user] = dashboardPageViewer($role);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-figure="savings">100.00</dd>', false)
        ->assertSee('data-figure="available-limit">300.00</dd>', false);
})->with([
    'admin' => [GroupRole::Admin],
    'treasurer' => [GroupRole::Treasurer],
    'secretary' => [GroupRole::Secretary],
    'member' => [GroupRole::Member],
]);

it('shows the cash position only to holders of the permission', function (GroupRole $role, bool $visible) {
    [$user] = dashboardPageViewer($role);

    $response = $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-figure="savings"', false);

    $visible
        ? $response->assertSee('data-figure="cash-position">100.00</dd>', false)
        : $response->assertDontSee('data-figure="cash-position"', false);
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, true],
    'secretary' => [GroupRole::Secretary, false],
    'member' => [GroupRole::Member, false],
]);

it('shows the awaiting decision count only to those who may decide', function (GroupRole $role, bool $visible) {
    [$user, $group] = dashboardPageViewer($role);
    dashboardPagePipeline($group);

    $response = $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-figure="savings"', false);

    $visible
        ? $response->assertSee('data-figure="awaiting-decision">3</dd>', false)
        : $response->assertDontSee('data-figure="awaiting-decision"', false);
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, true],
    'secretary' => [GroupRole::Secretary, true],
    'member' => [GroupRole::Member, false],
]);

it('shows the awaiting disbursement count only to those who may disburse', function (GroupRole $role, bool $visible) {
    [$user, $group] = dashboardPageViewer($role);
    dashboardPagePipeline($group);

    $response = $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-figure="savings"', false);

    $visible
        ? $response->assertSee('data-figure="awaiting-disbursement">2</dd>', false)
        : $response->assertDontSee('data-figure="awaiting-disbursement"', false);
})->with([
    'admin' => [GroupRole::Admin, false],
    'treasurer' => [GroupRole::Treasurer, true],
    'secretary' => [GroupRole::Secretary, false],
    'member' => [GroupRole::Member, false],
]);

it('never shows another member\'s savings to an ordinary member', function () {
    [$user, $group] = dashboardPageViewer(GroupRole::Member);
    $other = Member::factory()->for($group)->create();

    app(CurrentGroup::class)->set($group);
    LedgerEntry::create([
        'member_id' => $other->id,
        'type' => LedgerEntryType::Contribution,
        'direction' => LedgerDirection::In,
        'amount' => 99999,
        'reference' => null,
        'occurred_on' => now()->toDateString(),
        'recorded_by' => $user->id,
    ]);
    app(CurrentGroup::class)->forget();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-figure="savings">100.00</dd>', false)
        ->assertDontSee('999.99');
});

it('shows the amount still owed on the viewer\'s own disbursed loan', function () {
    [$user, , $member] = dashboardPageViewer(GroupRole::Member);

    $loan = \App\Models\Loan::factory()->create([
        'member_id' => $member->id,
        'status' => \App\Enums\LoanStatus::Disbursed,
    ]);
    \App\Models\LoanInstallment::factory()->create(['loan_id' => $loan->id]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-figure="loan-owed">183.34</dd>', false)
        ->assertDontSee('You have no disbursed loans.');
});

it('tells a member with no disbursed loans that there are none', function () {
    [$user] = dashboardPageViewer(GroupRole::Member);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-figure="savings"', false)
        ->assertSee('You have no disbursed loans.');
});

it('shows no figures to a user with no group', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('groups.create'))
        ->assertDontSee('data-figure="savings"', false);
});
