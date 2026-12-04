<?php

use App\Enums\GroupRole;
use App\Enums\MemberStatus;
use App\Models\Group;
use App\Models\Member;
use App\Models\User;
use Spatie\Permission\PermissionRegistrar;

it('shows the loans link in both the desktop and responsive menus to an active member', function () {
    $group = Group::factory()->create();
    $user = User::factory()->create();
    Member::factory()->for($group)->create([
        'user_id' => $user->id,
        'status' => MemberStatus::Active->value,
    ]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole(GroupRole::Member->value);
    $user->unsetRelation('roles')->unsetRelation('permissions');

    $content = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

    expect(substr_count($content, 'href="'.route('loans.index').'"'))->toBe(2);
});

it('hides the loans link from a user with no active membership', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee(route('loans.index'));
});
