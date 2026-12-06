<?php

declare(strict_types=1);

use App\Actions\Groups\CreateGroup;
use App\Enums\GroupPermission;
use App\Enums\InterestMethod;
use App\Enums\MemberStatus;
use App\Models\Group;
use App\Models\Member;
use App\Models\Scopes\GroupScope;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

it('creates the group with the schema defaults', function () {
    $user = User::factory()->create();

    $group = app(CreateGroup::class)->handle($user, 'Umoja Chama')->fresh();

    expect($group->name)->toBe('Umoja Chama')
        ->and($group->currency)->toBe('KES')
        ->and($group->interest_method)->toBe(InterestMethod::Flat)
        ->and($group->interest_rate_bps)->toBe(1000)
        ->and($group->loan_limit_multiplier)->toBe(3)
        ->and((int) $group->approvals_required)->toBe(2);
});

it('provisions the four roles for the new group', function () {
    $user = User::factory()->create();

    $group = app(CreateGroup::class)->handle($user, 'Umoja Chama');

    expect(Role::query()->where('group_id', $group->id)->pluck('name')->sort()->values()->all())
        ->toBe(['admin', 'member', 'secretary', 'treasurer']);
});

it('links an active member record to the creator', function () {
    $user = User::factory()->create();

    $group = app(CreateGroup::class)->handle($user, 'Umoja Chama');

    $members = Member::withoutGlobalScope(GroupScope::class)->where('group_id', $group->id)->get();

    expect($members)->toHaveCount(1)
        ->and($members->first()->user_id)->toBe($user->id)
        ->and($members->first()->name)->toBe($user->name)
        ->and($members->first()->status)->toBe(MemberStatus::Active)
        ->and($members->first()->joined_on->toDateString())->toBe(now()->toDateString());
});

it('makes the creator the admin of the new group only', function () {
    $user = User::factory()->create();

    $group = app(CreateGroup::class)->handle($user, 'Umoja Chama');

    setPermissionsTeamId($group->id);
    $user->unsetRelation('roles')->unsetRelation('permissions');

    expect($user->hasRole('admin'))->toBeTrue()
        ->and($user->hasRole('treasurer'))->toBeFalse()
        ->and($user->hasPermissionTo(GroupPermission::RecordContribution->value))->toBeTrue();
});

it('restores the previous permissions team id', function () {
    $user = User::factory()->create();
    setPermissionsTeamId(4242);

    app(CreateGroup::class)->handle($user, 'Umoja Chama');

    expect(app(PermissionRegistrar::class)->getPermissionsTeamId())->toBe(4242);
});

it('leaves the current group untouched', function () {
    $user = User::factory()->create();

    app(CreateGroup::class)->handle($user, 'Umoja Chama');

    expect(app(CurrentGroup::class)->id())->toBeNull();
});

it('rolls back the group, roles and permissions when the member cannot be created', function () {
    $user = User::factory()->create();
    Member::creating(function (): never {
        throw new RuntimeException('boom');
    });

    expect(fn () => app(CreateGroup::class)->handle($user, 'Doomed Chama'))
        ->toThrow(RuntimeException::class, 'boom');

    expect(Group::query()->count())->toBe(0)
        ->and(Role::query()->count())->toBe(0)
        ->and(Permission::query()->count())->toBe(0);
});
