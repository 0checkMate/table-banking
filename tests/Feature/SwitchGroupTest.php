<?php

declare(strict_types=1);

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

function switcherUser(Group ...$groups): User
{
    $user = User::factory()->create();

    foreach ($groups as $group) {
        Member::factory()->for($group)->create(['user_id' => $user->id]);
    }

    return $user;
}

it('redirects a guest to the login page', function () {
    $this->put('/current-group', [])->assertRedirect(route('login'));
});

it('switches to another group the user belongs to', function () {
    $a = Group::factory()->create();
    $b = Group::factory()->create();

    $this->actingAs(switcherUser($a, $b))
        ->put('/current-group', ['group_id' => $b->id])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('current_group_id', $b->id);
});

it('rejects a group the user does not belong to', function () {
    $own = Group::factory()->create();
    $foreign = Group::factory()->create();

    $this->actingAs(switcherUser($own))
        ->put('/current-group', ['group_id' => $foreign->id])
        ->assertSessionHasErrors('group_id')
        ->assertSessionMissing('current_group_id');
});

it('rejects a group the user has exited', function () {
    $own = Group::factory()->create();
    $former = Group::factory()->create();
    $user = switcherUser($own);
    Member::factory()->for($former)->create(['user_id' => $user->id, 'status' => MemberStatus::Exited]);

    $this->actingAs($user)
        ->put('/current-group', ['group_id' => $former->id])
        ->assertSessionHasErrors('group_id');
});

it('rejects a missing group', function () {
    $this->actingAs(switcherUser(Group::factory()->create()))
        ->put('/current-group', [])
        ->assertSessionHasErrors('group_id');
});

it('shows the switcher only to users with more than one active group', function () {
    $a = Group::factory()->create();
    $b = Group::factory()->create();

    $this->actingAs(switcherUser($a))->get('/dashboard')
        ->assertOk()
        ->assertDontSee(route('current-group.update'));

    $this->actingAs(switcherUser($a, $b))->get('/dashboard')
        ->assertOk()
        ->assertSee(route('current-group.update'));
});
