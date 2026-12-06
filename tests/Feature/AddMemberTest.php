<?php

declare(strict_types=1);

use App\Actions\Members\AddMember;
use App\Enums\MemberStatus;
use App\Exceptions\MemberRejected;
use App\Models\Group;
use App\Models\Member;
use App\Support\CurrentGroup;

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
});

it('adds an active member to the current group', function () {
    $member = app(AddMember::class)->handle('Jane Wanjiru', '0712 345 678');

    $fresh = $member->fresh();

    expect($fresh->group_id)->toBe($this->group->id)
        ->and($fresh->name)->toBe('Jane Wanjiru')
        ->and($fresh->status)->toBe(MemberStatus::Active)
        ->and($fresh->user_id)->toBeNull()
        ->and($fresh->joined_on->toDateString())->toBe(now()->toDateString());
});

it('stores the phone in E.164 form and trims the name', function () {
    $member = app(AddMember::class)->handle('  Jane Wanjiru  ', '0712 345 678');

    expect($member->fresh()->phone)->toBe('+254712345678')
        ->and($member->fresh()->name)->toBe('Jane Wanjiru');
});

it('rejects a phone already used in the group', function () {
    Member::factory()->for($this->group)->create(['phone' => '+254712345678']);

    expect(fn () => app(AddMember::class)->handle('Other Person', '+254712345678'))
        ->toThrow(MemberRejected::class, 'phone');
});

it('rejects a duplicate phone written in another format', function () {
    Member::factory()->for($this->group)->create(['phone' => '+254712345678']);

    expect(fn () => app(AddMember::class)->handle('Other Person', '0712 345 678'))
        ->toThrow(MemberRejected::class, 'phone');

    expect(Member::query()->count())->toBe(1);
});

it('allows the same phone in a different group', function () {
    $other = Group::factory()->create();
    Member::factory()->for($other)->create(['phone' => '+254712345678']);

    $member = app(AddMember::class)->handle('Jane Wanjiru', '0712345678');

    expect($member->fresh()->group_id)->toBe($this->group->id);
});

it('rejects an invalid phone', function () {
    expect(fn () => app(AddMember::class)->handle('Jane Wanjiru', 'abc'))
        ->toThrow(MemberRejected::class, 'phone');

    expect(Member::query()->count())->toBe(0);
});

it('rejects a blank name', function () {
    expect(fn () => app(AddMember::class)->handle('   ', '0712345678'))
        ->toThrow(MemberRejected::class, 'name');
});

it('refuses to add a member without a current group', function () {
    app(CurrentGroup::class)->forget();

    expect(fn () => app(AddMember::class)->handle('Jane Wanjiru', '0712345678'))
        ->toThrow(LogicException::class);
});
