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
function memberAccessViewsContext(GroupRole $viewerRole, ?GroupRole $targetRole = null): array
{
    $group = Group::factory()->create();
    $viewer = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $viewer->id]);

    $targetUser = $targetRole !== null ? User::factory()->create() : null;
    $target = Member::factory()->for($group)->create([
        'name' => 'Target Person',
        'user_id' => $targetUser?->id,
    ]);

    setPermissionsTeamId($group->id);
    $viewer->assignRole($viewerRole->value);
    $targetUser?->assignRole($targetRole->value);
    $viewer->unsetRelation('roles')->unsetRelation('permissions');

    app(CurrentGroup::class)->forget();

    return [$viewer, $group, $target];
}

it('shows the email link form for an unlinked member to the admin', function () {
    [$viewer, , $target] = memberAccessViewsContext(GroupRole::Admin);

    $this->actingAs($viewer)->get(route('members.edit', $target))
        ->assertOk()
        ->assertSee('action="'.route('members.update', $target).'"', false)
        ->assertSee('action="'.route('members.login', $target).'"', false)
        ->assertSee('name="email"', false)
        ->assertDontSee('action="'.route('members.role', $target).'"', false);
});

it('shows the role selector for a linked member to the admin', function () {
    [$viewer, , $target] = memberAccessViewsContext(GroupRole::Admin, GroupRole::Treasurer);

    $this->actingAs($viewer)->get(route('members.edit', $target))
        ->assertOk()
        ->assertSee('action="'.route('members.update', $target).'"', false)
        ->assertSee('action="'.route('members.role', $target).'"', false)
        ->assertSee('<option value="treasurer" selected>', false)
        ->assertDontSee('<option value="admin" selected>', false)
        ->assertDontSee('action="'.route('members.login', $target).'"', false);
});

it('hides the login and role controls from the secretary on the edit page', function () {
    [$viewer, , $target] = memberAccessViewsContext(GroupRole::Secretary);

    $this->actingAs($viewer)->get(route('members.edit', $target))
        ->assertOk()
        ->assertSee('action="'.route('members.update', $target).'"', false)
        ->assertDontSee('action="'.route('members.login', $target).'"', false)
        ->assertDontSee('name="email"', false);
});

it('shows the login state and role on the list to the admin', function () {
    [$viewer, $group] = memberAccessViewsContext(GroupRole::Admin, GroupRole::Treasurer);
    Member::factory()->for($group)->create(['name' => 'Unlinked Person']);

    $this->actingAs($viewer)->get(route('members.index'))
        ->assertOk()
        ->assertSee('Target Person')
        ->assertSee('Unlinked Person')
        ->assertSee('Not linked')
        ->assertSee('Treasurer');
});

it('hides the login state and role from the secretary on the list', function () {
    [$viewer, $group] = memberAccessViewsContext(GroupRole::Secretary, GroupRole::Treasurer);
    Member::factory()->for($group)->create(['name' => 'Unlinked Person']);

    $this->actingAs($viewer)->get(route('members.index'))
        ->assertOk()
        ->assertSee('Target Person')
        ->assertSee('Unlinked Person')
        ->assertDontSee('Not linked')
        ->assertDontSee('Treasurer');
});
