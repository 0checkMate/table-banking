<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

function dashboardStatementLinkPerson(Group $group, GroupRole $role): array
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
});

it('links every active member to their own statement', function (GroupRole $role) {
    [$user, $own] = dashboardStatementLinkPerson($this->group, $role);
    $other = Member::factory()->for($this->group)->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('href="'.route('members.statement', $own).'"', false)
        ->assertDontSee('href="'.route('members.statement', $other).'"', false);
})->with([
    'admin' => [GroupRole::Admin],
    'treasurer' => [GroupRole::Treasurer],
    'secretary' => [GroupRole::Secretary],
    'member' => [GroupRole::Member],
]);

it('shows no statement link to a user without a group', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('You are not a member of any group yet.')
        ->assertDontSee('Your statement');
});
