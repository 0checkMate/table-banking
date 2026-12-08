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

it('grants loan permissions by role', function (GroupRole $role, array $expected) {
    $group = Group::factory()->create();
    $user = User::factory()->create();

    setPermissionsTeamId($group->id);
    $user->assignRole($role->value);

    foreach ([GroupPermission::RequestLoan, GroupPermission::ApproveLoan, GroupPermission::DisburseLoan] as $permission) {
        expect($user->hasPermissionTo($permission->value))
            ->toBe(in_array($permission, $expected, true), $role->value.' / '.$permission->value);
    }
})->with([
    'admin' => [GroupRole::Admin, [GroupPermission::RequestLoan, GroupPermission::ApproveLoan]],
    'treasurer' => [GroupRole::Treasurer, [GroupPermission::RequestLoan, GroupPermission::ApproveLoan, GroupPermission::DisburseLoan]],
    'secretary' => [GroupRole::Secretary, [GroupPermission::RequestLoan, GroupPermission::ApproveLoan]],
    'member' => [GroupRole::Member, [GroupPermission::RequestLoan]],
]);

it('grants repayment recording by role', function (GroupRole $role, bool $allowed) {
    $group = Group::factory()->create();
    $user = User::factory()->create();

    setPermissionsTeamId($group->id);
    $user->assignRole($role->value);

    expect($user->hasPermissionTo(GroupPermission::RecordRepayment->value))->toBe($allowed);
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, true],
    'secretary' => [GroupRole::Secretary, false],
    'member' => [GroupRole::Member, false],
]);

it('grants repayment history viewing by role', function (GroupRole $role, bool $allowed) {
    $group = Group::factory()->create();
    $user = User::factory()->create();

    setPermissionsTeamId($group->id);
    $user->assignRole($role->value);

    expect($user->hasPermissionTo(GroupPermission::ViewRepayments->value))->toBe($allowed);
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, true],
    'secretary' => [GroupRole::Secretary, false],
    'member' => [GroupRole::Member, false],
]);

it('grants member management by role', function (GroupRole $role, bool $allowed) {
    $group = Group::factory()->create();
    $user = User::factory()->create();

    setPermissionsTeamId($group->id);
    $user->assignRole($role->value);

    expect($user->hasPermissionTo(GroupPermission::ManageMembers->value))->toBe($allowed);
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, false],
    'secretary' => [GroupRole::Secretary, true],
    'member' => [GroupRole::Member, false],
]);

it('grants role assignment by role', function (GroupRole $role, bool $allowed) {
    $group = Group::factory()->create();
    $user = User::factory()->create();

    setPermissionsTeamId($group->id);
    $user->assignRole($role->value);

    expect($user->hasPermissionTo(GroupPermission::AssignRoles->value))->toBe($allowed);
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, false],
    'secretary' => [GroupRole::Secretary, false],
    'member' => [GroupRole::Member, false],
]);

it('provisions the role assignment permission for a new group', function () {
    Group::factory()->create();

    expect(Permission::where('name', 'roles.assign')->count())->toBe(1);
});
