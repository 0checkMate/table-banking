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
