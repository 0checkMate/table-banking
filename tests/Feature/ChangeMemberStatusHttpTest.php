<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Enums\LoanStatus;
use App\Enums\MemberStatus;
use App\Models\Group;
use App\Models\Loan;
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
function memberStatusHttpContext(GroupRole $role): array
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

function memberStatusHttpStored(Member $member): Member
{
    return Member::query()->withoutGlobalScope(GroupScope::class)->findOrFail($member->id);
}

it('exits a member and redirects to the list with a banner', function (GroupRole $role) {
    [$user, , , $target] = memberStatusHttpContext($role);

    $response = $this->actingAs($user)->put(route('members.status', $target), ['status' => 'exited']);

    $response->assertRedirect(route('members.index'));
    $response->assertSessionHas('banner', 'Member exited.');
    expect(memberStatusHttpStored($target)->status)->toBe(MemberStatus::Exited);
})->with([
    'admin' => [GroupRole::Admin],
    'secretary' => [GroupRole::Secretary],
]);

it('reactivates an exited member with a banner', function () {
    [$user, , , $target] = memberStatusHttpContext(GroupRole::Admin);
    $target->forceFill(['status' => MemberStatus::Exited])->save();

    $response = $this->actingAs($user)->put(route('members.status', $target), ['status' => 'active']);

    $response->assertRedirect(route('members.index'));
    $response->assertSessionHas('banner', 'Member reactivated.');
    expect(memberStatusHttpStored($target)->status)->toBe(MemberStatus::Active);
});

it('forbids the status change to treasurer and member', function (GroupRole $role) {
    [$user, , , $target] = memberStatusHttpContext($role);

    $this->actingAs($user)->put(route('members.status', $target), ['status' => 'exited'])
        ->assertForbidden();

    expect(memberStatusHttpStored($target)->status)->toBe(MemberStatus::Active);
})->with([
    'treasurer' => [GroupRole::Treasurer],
    'member' => [GroupRole::Member],
]);

it('returns 404 and changes nothing for a member of another group', function () {
    [$user, , , $target] = memberStatusHttpContext(GroupRole::Admin);
    $outsider = Member::factory()->create();

    $this->actingAs($user)->put(route('members.status', $target), ['status' => 'exited'])
        ->assertRedirect(route('members.index'));

    $this->actingAs($user)->put(route('members.status', $outsider), ['status' => 'exited'])
        ->assertNotFound();

    expect(memberStatusHttpStored($outsider)->status)->toBe(MemberStatus::Active);
});

it('rejects a missing or unknown status value', function (mixed $value) {
    [$user, , , $target] = memberStatusHttpContext(GroupRole::Admin);

    $response = $this->actingAs($user)->put(route('members.status', $target), ['status' => $value]);

    $response->assertSessionHasErrors('status');
    expect(memberStatusHttpStored($target)->status)->toBe(MemberStatus::Active);
})->with([
    'missing' => [null],
    'unknown' => ['deleted'],
]);

it('refuses an exit while the member has an open loan', function () {
    [$user, , , $target] = memberStatusHttpContext(GroupRole::Admin);
    Loan::factory()->create(['member_id' => $target->id, 'status' => LoanStatus::Disbursed]);

    $response = $this->actingAs($user)->put(route('members.status', $target), ['status' => 'exited']);

    $response->assertSessionHasErrors('member');
    expect(memberStatusHttpStored($target)->status)->toBe(MemberStatus::Active);
});

it('refuses the only admin exiting themselves', function () {
    [$user, , $actor] = memberStatusHttpContext(GroupRole::Admin);

    $response = $this->actingAs($user)->put(route('members.status', $actor), ['status' => 'exited']);

    $response->assertSessionHasErrors('member');
    expect(memberStatusHttpStored($actor)->status)->toBe(MemberStatus::Active);
});

it('shows the refusal on the list page after the redirect', function () {
    [$user, , , $target] = memberStatusHttpContext(GroupRole::Admin);
    Loan::factory()->create(['member_id' => $target->id, 'status' => LoanStatus::Approved]);

    $this->actingAs($user)
        ->from(route('members.index'))
        ->followingRedirects()
        ->put(route('members.status', $target), ['status' => 'exited'])
        ->assertSee('Add a member')
        ->assertSee('An exit is refused while the member has an open loan.');
});

it('ignores a client-supplied group_id and user_id', function () {
    [$user, $group, , $target] = memberStatusHttpContext(GroupRole::Admin);
    $otherGroup = Group::factory()->create();

    $this->actingAs($user)->put(route('members.status', $target), [
        'status' => 'exited',
        'group_id' => $otherGroup->id,
        'user_id' => $user->id,
    ])->assertRedirect(route('members.index'));

    $stored = memberStatusHttpStored($target);
    expect($stored->group_id)->toBe($group->id)
        ->and($stored->user_id)->toBeNull()
        ->and($stored->status)->toBe(MemberStatus::Exited);
});

it('shows Exit for active members and Reactivate for exited members', function () {
    [$user, $group, , $active] = memberStatusHttpContext(GroupRole::Admin);
    $exited = Member::factory()->for($group)->create(['status' => MemberStatus::Exited]);

    $this->actingAs($user)->get(route('members.index'))
        ->assertOk()
        ->assertSee('action="'.route('members.status', $active).'"', false)
        ->assertSee('action="'.route('members.status', $exited).'"', false)
        ->assertSee('value="exited"', false)
        ->assertSee('value="active"', false)
        ->assertSee('Exit')
        ->assertSee('Reactivate');
});
