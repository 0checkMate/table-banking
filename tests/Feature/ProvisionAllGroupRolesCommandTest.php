<?php

declare(strict_types=1);

use App\Enums\GroupPermission;
use App\Models\Group;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(fn () => app(PermissionRegistrar::class)->forgetCachedPermissions());

it('restores role permissions for every existing group', function () {
    $groups = Group::factory()->count(2)->create();

    Role::query()->get()->each(fn (Role $role) => $role->syncPermissions([]));

    foreach ($groups as $group) {
        $admin = Role::query()->where('group_id', $group->id)->where('name', 'admin')->firstOrFail();
        expect($admin->permissions()->count())->toBe(0);
    }

    $this->artisan('groups:provision-roles')->assertSuccessful();

    foreach ($groups as $group) {
        $admin = Role::query()->where('group_id', $group->id)->where('name', 'admin')->firstOrFail();
        expect($admin->permissions->pluck('name')->all())
            ->toContain(GroupPermission::RecordContribution->value)
            ->toContain(GroupPermission::ManageMembers->value);
    }
});

it('is idempotent when run repeatedly', function () {
    Group::factory()->count(2)->create();

    $this->artisan('groups:provision-roles')->assertSuccessful();
    $this->artisan('groups:provision-roles')->assertSuccessful();

    expect(Role::query()->count())->toBe(8)
        ->and(Permission::query()->count())->toBe(count(GroupPermission::cases()));
});

it('reports how many groups were provisioned', function () {
    Group::factory()->count(2)->create();

    $this->artisan('groups:provision-roles')
        ->expectsOutputToContain('2 group(s)')
        ->assertSuccessful();
});
