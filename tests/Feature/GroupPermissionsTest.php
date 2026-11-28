<?php

declare(strict_types=1);

use App\Actions\Groups\ProvisionGroupRoles;
use App\Enums\GroupPermission;
use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

beforeEach(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());

it('grants contribution recording by role', function (GroupRole $role, bool $allowed) {
    $group = Group::factory()->create();
    $user = User::factory()->create();

    setPermissionsTeamId($group->id);
    $user->assignRole($role->value);

    expect($user->hasPermissionTo(GroupPermission::RecordContribution->value))->toBe($allowed);
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, true],
    'secretary' => [GroupRole::Secretary, false],
    'member' => [GroupRole::Member, false],
]);

it('does not carry a permission from one group into another', function () {
    $a = Group::factory()->create();
    $b = Group::factory()->create();
    $user = User::factory()->create();

    setPermissionsTeamId($a->id);
    $user->assignRole(GroupRole::Treasurer->value);

    expect($user->hasPermissionTo(GroupPermission::RecordContribution->value))->toBeTrue();

    setPermissionsTeamId($b->id);
    $user->unsetRelation('roles')->unsetRelation('permissions');

    expect($user->hasPermissionTo(GroupPermission::RecordContribution->value))->toBeFalse();
});

it('does not duplicate permissions when provisioning runs again', function () {
    $group = Group::factory()->create();

    app(ProvisionGroupRoles::class)->handle($group);

    expect(Permission::where('name', GroupPermission::RecordContribution->value)->count())->toBe(1);
});
