<?php

declare(strict_types=1);

use App\Actions\Ledger\RecordContribution;
use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

/**
 * A funded group: the borrower holds the member role and has savings;
 * the other members hold the treasurer role and are eligible approvers.
 *
 * @return array{0: User, 1: Group, 2: Member}
 */
function loanHttpContext(int $approvers = 2, int $savings = 100000): array
{
    $group = Group::factory()->create();
    $group->forceFill(['loan_limit_multiplier' => 3, 'approvals_required' => 2])->save();

    $user = User::factory()->create();
    $borrower = Member::factory()->for($group)->create(['user_id' => $user->id]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole(GroupRole::Member->value);

    for ($i = 0; $i < $approvers; $i++) {
        $approver = User::factory()->create();
        Member::factory()->for($group)->create(['user_id' => $approver->id]);
        $approver->assignRole(GroupRole::Treasurer->value);
    }

    app(CurrentGroup::class)->set($group);
    app(RecordContribution::class)->handle($borrower, $savings * 100, now(), $user, null);
    app(CurrentGroup::class)->forget();

    return [$user, $group, $borrower];
}

/**
 * @return array<string, string>
 */
function loanHttpPayload(array $overrides = []): array
{
    return array_merge(['principal' => '50000.00', 'term_months' => '6'], $overrides);
}

it('redirects a guest to the login page', function () {
    $this->post('/loans', [])->assertRedirect(route('login'));
});

it('forbids a user with no active membership', function () {
    $this->actingAs(User::factory()->create())
        ->post('/loans', loanHttpPayload())
        ->assertForbidden();

    $this->assertDatabaseCount('loans', 0);
});

it('records a requested loan for the requesting user\'s own member record', function () {
    [$user, $group, $borrower] = loanHttpContext();

    $this->actingAs($user)
        ->post('/loans', loanHttpPayload())
        ->assertRedirect(route('loans.index'))
        ->assertSessionHas('banner');

    $this->assertDatabaseCount('loans', 1);
    $this->assertDatabaseHas('loans', [
        'group_id' => $group->id,
        'member_id' => $borrower->id,
        'principal' => 5000000,
        'term_months' => 6,
        'status' => 'requested',
        'requested_by' => $user->id,
    ]);
});

it('ignores a client-supplied member id', function () {
    [$user, $group, $borrower] = loanHttpContext();
    $other = Member::factory()->for($group)->create();

    $this->actingAs($user)
        ->post('/loans', loanHttpPayload(['member_id' => (string) $other->id]))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('loans', ['member_id' => $borrower->id]);
    $this->assertDatabaseMissing('loans', ['member_id' => $other->id]);
});

it('rejects an invalid principal', function (string $principal) {
    [$user] = loanHttpContext();

    $this->actingAs($user)
        ->post('/loans', loanHttpPayload(['principal' => $principal]))
        ->assertSessionHasErrors('principal');

    $this->assertDatabaseCount('loans', 0);
})->with(['19.999', '0', 'abc', '-5', '']);

it('rejects an invalid term', function (string $term) {
    [$user] = loanHttpContext();

    $this->actingAs($user)
        ->post('/loans', loanHttpPayload(['term_months' => $term]))
        ->assertSessionHasErrors('term_months');

    $this->assertDatabaseCount('loans', 0);
})->with(['0', '-1', 'abc', '1.5', '121', '']);

it('returns a limit rejection as a form-level error', function () {
    [$user] = loanHttpContext();

    $this->actingAs($user)
        ->post('/loans', loanHttpPayload(['principal' => '400000.00']))
        ->assertSessionHasErrors('loan');

    $this->assertDatabaseCount('loans', 0);
});

it('returns an insufficient-approvers rejection as a form-level error', function () {
    [$user] = loanHttpContext(approvers: 1);

    $this->actingAs($user)
        ->post('/loans', loanHttpPayload())
        ->assertSessionHasErrors('loan');

    $this->assertDatabaseCount('loans', 0);
});

it('redirects a guest from the request form to the login page', function () {
    $this->get('/loans/create')->assertRedirect(route('login'));
});

it('forbids the request form to a user with no active membership', function () {
    $this->actingAs(User::factory()->create())->get('/loans/create')->assertForbidden();
});

it('shows the request form without a member field', function () {
    [$user] = loanHttpContext();

    $this->actingAs($user)
        ->get('/loans/create')
        ->assertOk()
        ->assertSee(route('loans.store'))
        ->assertDontSee('name="member_id"', false);
});
