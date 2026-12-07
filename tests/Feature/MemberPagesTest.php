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
 * @return array{0: User, 1: Group}
 */
function memberPagesContext(GroupRole $role): array
{
    $group = Group::factory()->create();
    $user = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $user->id]);

    setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $user->unsetRelation('roles')->unsetRelation('permissions');

    app(CurrentGroup::class)->forget();

    return [$user, $group];
}

it('lists the members of the current group only', function () {
    [$user, $group] = memberPagesContext(GroupRole::Admin);
    Member::factory()->for($group)->create(['name' => 'Listed Member', 'phone' => '+254722000111']);
    Member::factory()->for(Group::factory()->create())->create(['name' => 'Foreign Member', 'phone' => '+254733000222']);

    $this->actingAs($user)->get(route('members.index'))
        ->assertOk()
        ->assertSee('Listed Member')
        ->assertSee('+254722000111')
        ->assertDontSee('Foreign Member')
        ->assertDontSee('+254733000222');
});

it('forbids the member list without the permission', function (GroupRole $role) {
    [$user] = memberPagesContext($role);

    $this->actingAs($user)->get(route('members.index'))->assertForbidden();
})->with([
    'treasurer' => [GroupRole::Treasurer],
    'member' => [GroupRole::Member],
]);

it('shows the add form to member managers', function (GroupRole $role) {
    [$user] = memberPagesContext($role);

    $this->actingAs($user)->get(route('members.create'))
        ->assertOk()
        ->assertSee(route('members.store'), false);
})->with([
    'admin' => [GroupRole::Admin],
    'secretary' => [GroupRole::Secretary],
]);

it('forbids the add form without the permission', function (GroupRole $role) {
    [$user] = memberPagesContext($role);

    $this->actingAs($user)->get(route('members.create'))->assertForbidden();
})->with([
    'treasurer' => [GroupRole::Treasurer],
    'member' => [GroupRole::Member],
]);

it('shows the members link to member managers', function (GroupRole $role) {
    [$user] = memberPagesContext($role);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('href="'.route('members.index').'"', false);
})->with([
    'admin' => [GroupRole::Admin],
    'secretary' => [GroupRole::Secretary],
]);

it('hides the members link from the treasurer', function () {
    [$user] = memberPagesContext(GroupRole::Treasurer);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('href="'.route('loans.index').'"', false)
        ->assertDontSee('href="'.route('members.index').'"', false);
});

it('shows the banner and the new member after adding one', function () {
    [$user] = memberPagesContext(GroupRole::Admin);

    $this->actingAs($user)->followingRedirects()
        ->post(route('members.store'), ['name' => 'Jane Wanjiru', 'phone' => '0712 345 678'])
        ->assertOk()
        ->assertSee('Member added.')
        ->assertSee('Jane Wanjiru')
        ->assertSee('+254712345678');
});
