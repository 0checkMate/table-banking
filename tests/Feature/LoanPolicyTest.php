<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\Loan;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

/**
 * @return array{0: User, 1: Group}
 */
function loanPolicyUserWithRole(GroupRole $role): array
{
    $group = Group::factory()->create();
    $user = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $user->id]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole($role->value);

    return [$user, $group];
}

it('grants loan abilities according to the role mapping', function (GroupRole $role, string $ability, bool $expected) {
    [$user, $group] = loanPolicyUserWithRole($role);
    app(CurrentGroup::class)->set($group);

    expect($user->can($ability, Loan::class))->toBe($expected);
})->with([
    'admin requestLoan' => [GroupRole::Admin, 'requestLoan', true],
    'admin decideLoan' => [GroupRole::Admin, 'decideLoan', true],
    'admin disburseLoan' => [GroupRole::Admin, 'disburseLoan', false],
    'treasurer requestLoan' => [GroupRole::Treasurer, 'requestLoan', true],
    'treasurer decideLoan' => [GroupRole::Treasurer, 'decideLoan', true],
    'treasurer disburseLoan' => [GroupRole::Treasurer, 'disburseLoan', true],
    'secretary requestLoan' => [GroupRole::Secretary, 'requestLoan', true],
    'secretary decideLoan' => [GroupRole::Secretary, 'decideLoan', true],
    'secretary disburseLoan' => [GroupRole::Secretary, 'disburseLoan', false],
    'member requestLoan' => [GroupRole::Member, 'requestLoan', true],
    'member decideLoan' => [GroupRole::Member, 'decideLoan', false],
    'member disburseLoan' => [GroupRole::Member, 'disburseLoan', false],
]);

it('fails closed when no current group is set', function (string $ability) {
    [$user] = loanPolicyUserWithRole(GroupRole::Treasurer);

    expect(app(CurrentGroup::class)->id())->toBeNull()
        ->and($user->can($ability, Loan::class))->toBeFalse();
})->with(['requestLoan', 'decideLoan', 'disburseLoan']);

it('denies a user who holds no role in the current group', function (string $ability) {
    $group = Group::factory()->create();
    app(CurrentGroup::class)->set($group);
    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);

    expect(User::factory()->create()->can($ability, Loan::class))->toBeFalse();
})->with(['requestLoan', 'decideLoan', 'disburseLoan']);
