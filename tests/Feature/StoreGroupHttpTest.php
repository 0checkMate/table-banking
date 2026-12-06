<?php

declare(strict_types=1);

use App\Models\Group;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

it('redirects a guest from the form to the login page', function () {
    $this->get('/groups/create')->assertRedirect(route('login'));
});

it('redirects a guest posting a group to the login page', function () {
    $this->post('/groups', ['name' => 'Umoja Chama'])->assertRedirect(route('login'));
});

it('shows the form to a user with no membership', function () {
    $this->actingAs(User::factory()->create())
        ->get('/groups/create')
        ->assertOk()
        ->assertSee(route('groups.store'));
});

it('creates the group, links the creator and switches to it', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->post('/groups', ['name' => 'Umoja Chama'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('banner', 'Group created.');

    $group = Group::query()->where('name', 'Umoja Chama')->firstOrFail();

    $this->assertDatabaseHas('members', [
        'group_id' => $group->id,
        'user_id' => $user->id,
        'status' => 'active',
    ]);
    $response->assertSessionHas('current_group_id', $group->id);
});

it('switches a user who already has a group to the new one', function () {
    $user = User::factory()->create();
    Member::factory()->for(Group::factory()->create())->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->post('/groups', ['name' => 'Second Chama']);

    $second = Group::query()->where('name', 'Second Chama')->firstOrFail();

    $response->assertSessionHas('current_group_id', $second->id);
});

it('rejects an invalid group name', function (string $name) {
    $this->actingAs(User::factory()->create())
        ->post('/groups', ['name' => $name])
        ->assertSessionHasErrors('name');

    $this->assertDatabaseCount('groups', 0);
})->with([
    'empty' => '',
    'too long' => str_repeat('a', 256),
]);

it('gives the creator working admin access to the new group', function () {
    $this->actingAs(User::factory()->create());

    $this->post('/groups', ['name' => 'Umoja Chama']);

    $this->get('/loans')->assertOk();
    $this->get('/contributions/create')->assertOk();
});

it('shows the create group link on the dashboard to a user with no group', function () {
    $this->actingAs(User::factory()->create())
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('href="'.route('groups.create').'"', false);
});

it('hides the create group link on the dashboard from a user who has a group', function () {
    $user = User::factory()->create();
    Member::factory()->for(Group::factory()->create())->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertDontSee('href="'.route('groups.create').'"', false);
});
