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
 * @return array{0: User, 1: Group, 2: Member, 3: Member, 4: User}
 */
function memberRoleHttpContext(GroupRole $role): array
{
    $group = Group::factory()->create();
    $user = User::factory()->create();
    $targetUser = User::factory()->create();
    $actor = Member::factory()->for($group)->create(['user_id' => $user->id]);
    $target = Member::factory()->for($group)->create(['name' => 'Target Person', 'user_id' => $targetUser->id]);

    setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $targetUser->assignRole(GroupRole::Member->value);
    $user->unsetRelation('roles')->unsetRelation('permissions');
    $targetUser->unsetRelation('roles')->unsetRelation('permissions');

    app(CurrentGroup::class)->forget();

    return [$user, $group, $actor, $target, $targetUser];
}

function memberRoleHttpStored(Member $member): Member
{
    return Member::query()->withoutGlobalScope(GroupScope::class)->findOrFail($member->id);
}

/**
 * @return list<string>
 */
function memberRoleHttpNamesOf(User $user, Group $group): array
{
    setPermissionsTeamId($group->id);

    return User::query()->findOrFail($user->id)->getRoleNames()->values()->all();
}

it('assigns a role and redirects to the list with a banner', function () {
    [$user, $group, , $target, $targetUser] = memberRoleHttpContext(GroupRole::Admin);

    $response = $this->actingAs($user)->put(route('members.role', $target), ['role' => 'treasurer']);

    $response->assertRedirect(route('members.index'));
    $response->assertSessionHas('banner', 'Role assigned.');
    expect(memberRoleHttpNamesOf($targetUser, $group))->toBe(['treasurer']);
});

it('forbids role assignment to secretary, treasurer and member', function (GroupRole $role) {
    [$user, $group, , $target, $targetUser] = memberRoleHttpContext($role);

    $this->actingAs($user)->put(route('members.role', $target), ['role' => 'treasurer'])
        ->assertForbidden();

    expect(memberRoleHttpNamesOf($targetUser, $group))->toBe(['member']);
})->with([
    'secretary' => [GroupRole::Secretary],
    'treasurer' => [GroupRole::Treasurer],
    'member' => [GroupRole::Member],
]);

it('returns 404 and changes nothing for a member of another group', function () {
    [$user, , , $target] = memberRoleHttpContext(GroupRole::Admin);
    $outsiderUser = User::factory()->create();
    $outsider = Member::factory()->create(['user_id' => $outsiderUser->id]);

    $this->actingAs($user)->put(route('members.role', $target), ['role' => 'secretary'])
        ->assertRedirect(route('members.index'));

    $this->actingAs($user)->put(route('members.role', $outsider), ['role' => 'secretary'])
        ->assertNotFound();

    expect(memberRoleHttpStored($outsider)->user_id)->toBe($outsiderUser->id);
    expect(memberRoleHttpNamesOf($outsiderUser, $outsider->group))->toBe([]);
});

it('rejects a missing or unknown role value', function (mixed $value) {
    [$user, $group, , $target, $targetUser] = memberRoleHttpContext(GroupRole::Admin);

    $response = $this->actingAs($user)->put(route('members.role', $target), ['role' => $value]);

    $response->assertSessionHasErrors('role');
    expect(memberRoleHttpNamesOf($targetUser, $group))->toBe(['member']);
})->with([
    'missing' => [null],
    'unknown' => ['owner'],
]);

it('refuses a member without a linked login', function () {
    [$user, $group] = memberRoleHttpContext(GroupRole::Admin);
    $unlinked = Member::factory()->for($group)->create();

    $response = $this->actingAs($user)->put(route('members.role', $unlinked), ['role' => 'treasurer']);

    $response->assertSessionHasErrors('member');
    expect(memberRoleHttpStored($unlinked)->user_id)->toBeNull();
});

it('refuses to demote the only admin', function () {
    [$user, $group, $actor] = memberRoleHttpContext(GroupRole::Admin);

    $response = $this->actingAs($user)->put(route('members.role', $actor), ['role' => 'member']);

    $response->assertSessionHasErrors('member');
    expect(memberRoleHttpNamesOf($user, $group))->toBe(['admin']);
});

it('shows the refusal on the list page after the redirect', function () {
    [$user, , $actor] = memberRoleHttpContext(GroupRole::Admin);

    $this->actingAs($user)
        ->from(route('members.index'))
        ->followingRedirects()
        ->put(route('members.role', $actor), ['role' => 'member'])
        ->assertSee('Add a member')
        ->assertSee('The last active admin cannot be demoted.');
});

it('ignores a client-supplied group_id, user_id and status', function () {
    [$user, $group, , $target, $targetUser] = memberRoleHttpContext(GroupRole::Admin);
    $otherGroup = Group::factory()->create();

    $this->actingAs($user)->put(route('members.role', $target), [
        'role' => 'treasurer',
        'group_id' => $otherGroup->id,
        'user_id' => $user->id,
        'status' => 'exited',
    ])->assertRedirect(route('members.index'));

    $stored = memberRoleHttpStored($target);
    expect($stored->group_id)->toBe($group->id)
        ->and($stored->user_id)->toBe($targetUser->id)
        ->and($stored->status)->toBe(MemberStatus::Active)
        ->and(memberRoleHttpNamesOf($targetUser, $group))->toBe(['treasurer']);
});
