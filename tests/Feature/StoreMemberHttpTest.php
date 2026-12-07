<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Enums\MemberStatus;
use App\Models\Group;
use App\Models\Member;
use App\Models\Scopes\GroupScope;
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
function memberHttpContext(GroupRole $role): array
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

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function memberHttpPayload(array $overrides = []): array
{
    return array_merge(['name' => 'Jane Wanjiru', 'phone' => '0712 345 678'], $overrides);
}

it('adds a member and redirects to the list with a banner', function (GroupRole $role) {
    [$user, $group] = memberHttpContext($role);

    $response = $this->actingAs($user)->post(route('members.store'), memberHttpPayload());

    $response->assertRedirect(route('members.index'));
    $response->assertSessionHas('banner', 'Member added.');

    $this->assertDatabaseHas('members', [
        'group_id' => $group->id,
        'name' => 'Jane Wanjiru',
        'phone' => '+254712345678',
    ]);
})->with([
    'admin' => [GroupRole::Admin],
    'secretary' => [GroupRole::Secretary],
]);

it('forbids adding a member without the permission', function (GroupRole $role) {
    [$user] = memberHttpContext($role);

    $response = $this->actingAs($user)->post(route('members.store'), memberHttpPayload());

    $response->assertForbidden();
    expect(Member::query()->withoutGlobalScope(GroupScope::class)->count())->toBe(1);
})->with([
    'treasurer' => [GroupRole::Treasurer],
    'member' => [GroupRole::Member],
]);

it('ignores a client-supplied group, status or user', function () {
    [$user, $group] = memberHttpContext(GroupRole::Admin);
    $otherGroup = Group::factory()->create();
    $stranger = User::factory()->create();

    $this->actingAs($user)->post(route('members.store'), memberHttpPayload([
        'group_id' => $otherGroup->id,
        'status' => 'exited',
        'user_id' => $stranger->id,
    ]))->assertRedirect(route('members.index'));

    $member = Member::query()->withoutGlobalScope(GroupScope::class)
        ->where('phone', '+254712345678')
        ->firstOrFail();

    expect($member->group_id)->toBe($group->id)
        ->and($member->status)->toBe(MemberStatus::Active)
        ->and($member->user_id)->toBeNull();
});

it('rejects invalid input under the matching key', function (array $overrides, string $key) {
    [$user] = memberHttpContext(GroupRole::Admin);

    $response = $this->actingAs($user)
        ->from(route('members.create'))
        ->post(route('members.store'), memberHttpPayload($overrides));

    $response->assertRedirect(route('members.create'));
    $response->assertSessionHasErrors($key);
    expect(Member::query()->withoutGlobalScope(GroupScope::class)->count())->toBe(1);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'missing phone' => [['phone' => ''], 'phone'],
    'invalid phone' => [['phone' => 'abc'], 'phone'],
    'name too long' => [['name' => str_repeat('a', 256)], 'name'],
]);

it('rejects a duplicate phone written in another format', function () {
    [$user, $group] = memberHttpContext(GroupRole::Admin);
    Member::factory()->for($group)->create(['phone' => '+254712345678']);

    $response = $this->actingAs($user)
        ->from(route('members.create'))
        ->post(route('members.store'), memberHttpPayload(['phone' => '0712 345 678']));

    $response->assertRedirect(route('members.create'));
    $response->assertSessionHasErrors('phone');
    expect(Member::query()->withoutGlobalScope(GroupScope::class)->count())->toBe(2);
});

it('allows a phone that belongs to a member of another group', function () {
    [$user, $group] = memberHttpContext(GroupRole::Admin);
    $otherGroup = Group::factory()->create();
    Member::factory()->for($otherGroup)->create(['phone' => '+254712345678']);

    $response = $this->actingAs($user)->post(route('members.store'), memberHttpPayload());

    $response->assertRedirect(route('members.index'));
    $this->assertDatabaseHas('members', ['group_id' => $group->id, 'phone' => '+254712345678']);
});

it('redirects a guest to the login page', function () {
    $this->post(route('members.store'), memberHttpPayload())
        ->assertRedirect(route('login'));
});
