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
 * @return array{0: User, 1: Group, 2: Member, 3: Member}
 */
function memberLinkHttpContext(GroupRole $role): array
{
    $group = Group::factory()->create();
    $user = User::factory()->create();
    $actor = Member::factory()->for($group)->create(['user_id' => $user->id]);
    $target = Member::factory()->for($group)->create(['name' => 'Target Person']);

    setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $user->unsetRelation('roles')->unsetRelation('permissions');

    app(CurrentGroup::class)->forget();

    return [$user, $group, $actor, $target];
}

function memberLinkHttpStored(Member $member): Member
{
    return Member::query()->withoutGlobalScope(GroupScope::class)->findOrFail($member->id);
}

it('links a registered account to a member and grants no role', function () {
    [$user, $group, , $target] = memberLinkHttpContext(GroupRole::Admin);
    $registered = User::factory()->create(['email' => 'registered@example.com']);

    $response = $this->actingAs($user)->put(route('members.login', $target), ['email' => 'registered@example.com']);

    $response->assertRedirect(route('members.index'));
    $response->assertSessionHas('banner', 'Login linked.');
    expect(memberLinkHttpStored($target)->user_id)->toBe($registered->id);

    setPermissionsTeamId($group->id);
    expect(User::query()->findOrFail($registered->id)->getRoleNames()->all())->toBe([]);
});

it('forbids linking to secretary, treasurer and member', function (GroupRole $role) {
    [$user, , , $target] = memberLinkHttpContext($role);
    User::factory()->create(['email' => 'registered@example.com']);

    $this->actingAs($user)->put(route('members.login', $target), ['email' => 'registered@example.com'])
        ->assertForbidden();

    expect(memberLinkHttpStored($target)->user_id)->toBeNull();
})->with([
    'secretary' => [GroupRole::Secretary],
    'treasurer' => [GroupRole::Treasurer],
    'member' => [GroupRole::Member],
]);

it('returns 404 and changes nothing for a member of another group', function () {
    [$user, , , $target] = memberLinkHttpContext(GroupRole::Admin);
    User::factory()->create(['email' => 'first@example.com']);
    User::factory()->create(['email' => 'second@example.com']);
    $outsider = Member::factory()->create();

    $this->actingAs($user)->put(route('members.login', $target), ['email' => 'first@example.com'])
        ->assertRedirect(route('members.index'));

    $this->actingAs($user)->put(route('members.login', $outsider), ['email' => 'second@example.com'])
        ->assertNotFound();

    expect(memberLinkHttpStored($outsider)->user_id)->toBeNull();
});

it('gives one generic refusal for emails that could reveal account status', function (string $email) {
    [$user, , , $target] = memberLinkHttpContext(GroupRole::Admin);

    $address = $email === '__actor__' ? $user->email : $email;

    $response = $this->actingAs($user)->put(route('members.login', $target), ['email' => $address]);

    $response->assertSessionHasErrors(['member' => 'No account could be linked with that email address.']);
    expect(memberLinkHttpStored($target)->user_id)->toBeNull();
})->with([
    'unregistered' => ['nobody@example.com'],
    'malformed' => ['not an email'],
    'already a member here' => ['__actor__'],
]);

it('shows the refusal on the list page after the redirect', function () {
    [$user, , , $target] = memberLinkHttpContext(GroupRole::Admin);

    $this->actingAs($user)
        ->from(route('members.index'))
        ->followingRedirects()
        ->put(route('members.login', $target), ['email' => 'nobody@example.com'])
        ->assertSee('Add a member')
        ->assertSee('No account could be linked with that email address.');
});

it('ignores a client-supplied user_id, group_id and status', function () {
    [$user, $group, , $target] = memberLinkHttpContext(GroupRole::Admin);
    $registered = User::factory()->create(['email' => 'registered@example.com']);
    $otherGroup = Group::factory()->create();

    $this->actingAs($user)->put(route('members.login', $target), [
        'email' => 'registered@example.com',
        'user_id' => $user->id,
        'group_id' => $otherGroup->id,
        'status' => 'exited',
    ])->assertRedirect(route('members.index'));

    $stored = memberLinkHttpStored($target);
    expect($stored->user_id)->toBe($registered->id)
        ->and($stored->group_id)->toBe($group->id)
        ->and($stored->status)->toBe(MemberStatus::Active);
});

it('rejects a missing email field', function () {
    [$user, , , $target] = memberLinkHttpContext(GroupRole::Admin);

    $response = $this->actingAs($user)->put(route('members.login', $target), []);

    $response->assertSessionHasErrors('email');
    expect(memberLinkHttpStored($target)->user_id)->toBeNull();
});
