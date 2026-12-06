<?php

declare(strict_types=1);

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
 * @return array{0: User, 1: Group, 2: Member}
 */
function httpContributionContext(GroupRole $role): array
{
    $group = Group::factory()->create();
    $user = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $user->id]);
    $payer = Member::factory()->for($group)->create();

    setPermissionsTeamId($group->id);
    $user->assignRole($role->value);

    return [$user, $group, $payer];
}

/**
 * @return array<string, string|int>
 */
function httpContributionPayload(Member $member, array $overrides = []): array
{
    return array_merge([
        'member_id' => $member->id,
        'amount' => '1500.50',
        'occurred_on' => now()->toDateString(),
        'reference' => 'QWE123XYZ9',
    ], $overrides);
}

it('redirects a guest to the login page', function () {
    $this->post('/contributions', [])->assertRedirect(route('login'));
});

it('forbids a secretary from recording a contribution', function () {
    [$user, , $payer] = httpContributionContext(GroupRole::Secretary);

    $this->actingAs($user)->post('/contributions', httpContributionPayload($payer))->assertForbidden();

    $this->assertDatabaseCount('ledger_entries', 0);
});

it('forbids a user with no active membership', function () {
    $group = Group::factory()->create();
    $payer = Member::factory()->for($group)->create();

    $this->actingAs(User::factory()->create())
        ->post('/contributions', httpContributionPayload($payer))
        ->assertForbidden();

    $this->assertDatabaseCount('ledger_entries', 0);
});

it('lets a treasurer record a contribution', function () {
    [$user, $group, $payer] = httpContributionContext(GroupRole::Treasurer);

    $this->actingAs($user)
        ->post('/contributions', httpContributionPayload($payer))
        ->assertRedirect(route('contributions.create'))
        ->assertSessionHas('banner');

    $this->assertDatabaseCount('ledger_entries', 1);
    $this->assertDatabaseHas('ledger_entries', [
        'group_id' => $group->id,
        'member_id' => $payer->id,
        'amount' => 150050,
        'reference' => 'QWE123XYZ9',
        'recorded_by' => $user->id,
    ]);
});

it('returns a duplicate reference as a validation error', function () {
    [$user, , $payer] = httpContributionContext(GroupRole::Treasurer);

    $this->actingAs($user)->post('/contributions', httpContributionPayload($payer));
    $this->actingAs($user)
        ->post('/contributions', httpContributionPayload($payer))
        ->assertSessionHasErrors('reference');

    $this->assertDatabaseCount('ledger_entries', 1);
});

it('rejects a member from another group', function () {
    [$user] = httpContributionContext(GroupRole::Treasurer);
    $foreign = Member::factory()->for(Group::factory()->create())->create();

    $this->actingAs($user)
        ->post('/contributions', httpContributionPayload($foreign))
        ->assertSessionHasErrors('member_id');

    $this->assertDatabaseCount('ledger_entries', 0);
});

it('rejects an invalid amount', function () {
    [$user, , $payer] = httpContributionContext(GroupRole::Treasurer);

    $this->actingAs($user)
        ->post('/contributions', httpContributionPayload($payer, ['amount' => '19.999']))
        ->assertSessionHasErrors('amount');

    $this->assertDatabaseCount('ledger_entries', 0);
});

it('shows a confirmation after a contribution is recorded', function () {
    [$user, , $payer] = httpContributionContext(GroupRole::Treasurer);

    $this->actingAs($user)
        ->followingRedirects()
        ->post('/contributions', httpContributionPayload($payer))
        ->assertSee('Contribution recorded.')
        ->assertSee('Date received');
});

it('shows the record contribution link only to permitted roles', function (GroupRole $role, bool $visible) {
    [$user] = httpContributionContext($role);

    $response = $this->actingAs($user)->get('/dashboard')->assertOk();

    $visible
        ? $response->assertSee(route('contributions.create'))
        : $response->assertDontSee(route('contributions.create'));
})->with([
    'treasurer' => [GroupRole::Treasurer, true],
    'secretary' => [GroupRole::Secretary, false],
]);
