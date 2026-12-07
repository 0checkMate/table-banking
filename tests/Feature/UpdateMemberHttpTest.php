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
 * @return array{0: User, 1: Group, 2: Member}
 */
function memberEditHttpContext(GroupRole $role): array
{
    $group = Group::factory()->create();
    $user = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $user->id]);
    $target = Member::factory()->for($group)->create([
        'name' => 'Target Person',
        'phone' => '+254700000001',
    ]);

    setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $user->unsetRelation('roles')->unsetRelation('permissions');

    app(CurrentGroup::class)->forget();

    return [$user, $group, $target];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function memberEditHttpPayload(array $overrides = []): array
{
    return array_merge(['name' => 'Renamed Person', 'phone' => '0712 345 678'], $overrides);
}

function memberEditHttpStored(Member $member): Member
{
    return Member::query()->withoutGlobalScope(GroupScope::class)->findOrFail($member->id);
}

it('shows the edit form prefilled to admin and secretary', function (GroupRole $role) {
    [$user, , $target] = memberEditHttpContext($role);

    $this->actingAs($user)->get(route('members.edit', $target))
        ->assertOk()
        ->assertSee('Edit member')
        ->assertSee('Target Person')
        ->assertSee('+254700000001')
        ->assertSee('action="'.route('members.update', $target).'"', false);
})->with([
    'admin' => [GroupRole::Admin],
    'secretary' => [GroupRole::Secretary],
]);

it('forbids the edit form to treasurer and member', function (GroupRole $role) {
    [$user, , $target] = memberEditHttpContext($role);

    $this->actingAs($user)->get(route('members.edit', $target))->assertForbidden();
})->with([
    'treasurer' => [GroupRole::Treasurer],
    'member' => [GroupRole::Member],
]);

it('returns 404 for the edit form of a member of another group', function () {
    [$user, , $target] = memberEditHttpContext(GroupRole::Admin);
    $outsider = Member::factory()->create();

    $this->actingAs($user)->get(route('members.edit', $target))->assertOk();
    $this->actingAs($user)->get(route('members.edit', $outsider))->assertNotFound();
});

it('updates a member and redirects to the list with a banner', function (GroupRole $role) {
    [$user, , $target] = memberEditHttpContext($role);

    $response = $this->actingAs($user)->put(route('members.update', $target), memberEditHttpPayload());

    $response->assertRedirect(route('members.index'));
    $response->assertSessionHas('banner', 'Member updated.');

    $stored = memberEditHttpStored($target);
    expect($stored->name)->toBe('Renamed Person')
        ->and($stored->phone)->toBe('+254712345678');
})->with([
    'admin' => [GroupRole::Admin],
    'secretary' => [GroupRole::Secretary],
]);

it('accepts the member\'s own phone in national format', function () {
    [$user, , $target] = memberEditHttpContext(GroupRole::Admin);

    $response = $this->actingAs($user)->put(
        route('members.update', $target),
        memberEditHttpPayload(['phone' => '0700 000 001']),
    );

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('members.index'));
    expect(memberEditHttpStored($target)->name)->toBe('Renamed Person');
});

it('rejects a phone that belongs to another member of the group', function () {
    [$user, $group, $target] = memberEditHttpContext(GroupRole::Admin);
    Member::factory()->for($group)->create(['phone' => '+254712345678']);

    $response = $this->actingAs($user)->put(route('members.update', $target), memberEditHttpPayload());

    $response->assertSessionHasErrors('phone');
    expect(memberEditHttpStored($target)->phone)->toBe('+254700000001');
});

it('rejects a phone that cannot be validated', function () {
    [$user, , $target] = memberEditHttpContext(GroupRole::Admin);

    $response = $this->actingAs($user)->put(
        route('members.update', $target),
        memberEditHttpPayload(['phone' => 'not-a-phone']),
    );

    $response->assertSessionHasErrors('phone');
    expect(memberEditHttpStored($target)->name)->toBe('Target Person');
});

it('rejects a blank name', function () {
    [$user, , $target] = memberEditHttpContext(GroupRole::Admin);

    $response = $this->actingAs($user)->put(
        route('members.update', $target),
        memberEditHttpPayload(['name' => '']),
    );

    $response->assertSessionHasErrors('name');
    expect(memberEditHttpStored($target)->phone)->toBe('+254700000001');
});

it('forbids the update to treasurer and member', function (GroupRole $role) {
    [$user, , $target] = memberEditHttpContext($role);

    $this->actingAs($user)->put(route('members.update', $target), memberEditHttpPayload())
        ->assertForbidden();

    expect(memberEditHttpStored($target)->name)->toBe('Target Person');
})->with([
    'treasurer' => [GroupRole::Treasurer],
    'member' => [GroupRole::Member],
]);

it('returns 404 and changes nothing for a member of another group', function () {
    [$user, , $target] = memberEditHttpContext(GroupRole::Admin);
    $outsider = Member::factory()->create(['name' => 'Outsider', 'phone' => '+254700000009']);

    $this->actingAs($user)->put(route('members.update', $target), memberEditHttpPayload())
        ->assertRedirect(route('members.index'));

    $this->actingAs($user)->put(
        route('members.update', $outsider),
        memberEditHttpPayload(['phone' => '0733 000 000']),
    )->assertNotFound();

    $stored = memberEditHttpStored($outsider);
    expect($stored->name)->toBe('Outsider')
        ->and($stored->phone)->toBe('+254700000009');
});

it('ignores a client-supplied status, user_id and group_id', function () {
    [$user, $group, $target] = memberEditHttpContext(GroupRole::Admin);
    $otherGroup = Group::factory()->create();

    $this->actingAs($user)->put(route('members.update', $target), memberEditHttpPayload([
        'status' => 'exited',
        'user_id' => $user->id,
        'group_id' => $otherGroup->id,
    ]))->assertRedirect(route('members.index'));

    $stored = memberEditHttpStored($target);
    expect($stored->status)->toBe(MemberStatus::Active)
        ->and($stored->user_id)->toBeNull()
        ->and($stored->group_id)->toBe($group->id);
});

it('shows the duplicate phone error on the edit page after the redirect', function () {
    [$user, $group, $target] = memberEditHttpContext(GroupRole::Admin);
    Member::factory()->for($group)->create(['phone' => '+254712345678']);

    $this->actingAs($user)
        ->from(route('members.edit', $target))
        ->followingRedirects()
        ->put(route('members.update', $target), memberEditHttpPayload())
        ->assertSee('Edit member')
        ->assertSee('That phone number already belongs to a member of this group.');
});

it('links each member in the list to the edit form', function () {
    [$user, , $target] = memberEditHttpContext(GroupRole::Admin);

    $this->actingAs($user)->get(route('members.index'))
        ->assertOk()
        ->assertSee('href="'.route('members.edit', $target).'"', false);
});
