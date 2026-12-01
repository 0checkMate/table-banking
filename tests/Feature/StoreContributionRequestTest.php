<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Enums\MemberStatus;
use App\Http\Requests\StoreContributionRequest;
use App\Models\Group;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->group = Group::factory()->create();
    $this->member = Member::factory()->for($this->group)->create();

    app(CurrentGroup::class)->set($this->group);
    setPermissionsTeamId($this->group->id);
});

function contributionInput(Member $member, array $overrides = []): array
{
    return array_merge([
        'member_id' => $member->id,
        'amount' => '1500.50',
        'occurred_on' => now()->toDateString(),
        'reference' => 'QWE123XYZ9',
    ], $overrides);
}

/**
 * @return list<string>
 */
function contributionErrorKeys(array $input): array
{
    return Validator::make($input, (new StoreContributionRequest)->rules())->errors()->keys();
}

it('accepts a valid contribution', function () {
    expect(contributionErrorKeys(contributionInput($this->member)))->toBe([]);
});

it('accepts a missing reference', function () {
    $input = contributionInput($this->member);
    unset($input['reference']);

    expect(contributionErrorKeys($input))->toBe([]);
});

it('rejects an invalid amount', function (string $amount) {
    expect(contributionErrorKeys(contributionInput($this->member, ['amount' => $amount])))
        ->toContain('amount');
})->with([
    'thousands separator' => ['1,500'],
    'three decimals' => ['1.234'],
    'negative' => ['-5'],
    'empty' => [''],
    'text' => ['abc'],
    'zero' => ['0'],
    'zero with decimals' => ['0.00'],
]);

it('rejects a member from another group', function () {
    $other = Member::factory()->for(Group::factory()->create())->create();

    expect(contributionErrorKeys(contributionInput($other)))->toContain('member_id');
});

it('rejects an exited member', function () {
    $exited = Member::factory()->for($this->group)->create(['status' => MemberStatus::Exited]);

    expect(contributionErrorKeys(contributionInput($exited)))->toContain('member_id');
});

it('rejects a missing member', function () {
    $input = contributionInput($this->member);
    unset($input['member_id']);

    expect(contributionErrorKeys($input))->toContain('member_id');
});

it('rejects a future date', function () {
    $input = contributionInput($this->member, ['occurred_on' => now()->addDay()->toDateString()]);

    expect(contributionErrorKeys($input))->toContain('occurred_on');
});

it('rejects a malformed date', function (string $date) {
    expect(contributionErrorKeys(contributionInput($this->member, ['occurred_on' => $date])))
        ->toContain('occurred_on');
})->with([
    'day first' => ['25/11/2026'],
    'text' => ['yesterday'],
    'empty' => [''],
]);

it('rejects an over-long reference', function () {
    expect(contributionErrorKeys(contributionInput($this->member, ['reference' => str_repeat('A', 41)])))
        ->toContain('reference');
});

it('accepts a reference at the column limit', function () {
    expect(contributionErrorKeys(contributionInput($this->member, ['reference' => str_repeat('A', 40)])))
        ->not->toContain('reference');
});

it('authorises by permission', function (GroupRole $role, bool $allowed) {
    $user = User::factory()->create();
    $user->assignRole($role->value);

    $request = new StoreContributionRequest;
    $request->setUserResolver(fn () => $user);

    expect($request->authorize())->toBe($allowed);
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, true],
    'secretary' => [GroupRole::Secretary, false],
    'member' => [GroupRole::Member, false],
]);
