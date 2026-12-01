<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Enums\MemberStatus;
use App\Models\Group;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function pageUserWithRole(Group $group, GroupRole $role): User
{
    $user = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $user->id, 'name' => 'Staff Person']);

    setPermissionsTeamId($group->id);
    $user->assignRole($role->value);

    return $user;
}

it('redirects a guest to the login page', function () {
    $this->get('/contributions/create')->assertRedirect(route('login'));
});

it('forbids a secretary', function () {
    $group = Group::factory()->create();

    $this->actingAs(pageUserWithRole($group, GroupRole::Secretary))
        ->get('/contributions/create')
        ->assertForbidden();
});

it('shows active members of the current group only', function () {
    $group = Group::factory()->create();
    Member::factory()->for($group)->create(['name' => 'Active Payer']);
    Member::factory()->for($group)->create(['name' => 'Exited Payer', 'status' => MemberStatus::Exited]);
    Member::factory()->for(Group::factory()->create())->create(['name' => 'Foreign Payer']);

    $this->actingAs(pageUserWithRole($group, GroupRole::Treasurer))
        ->get('/contributions/create')
        ->assertOk()
        ->assertSee('Active Payer')
        ->assertDontSee('Exited Payer')
        ->assertDontSee('Foreign Payer');
});
