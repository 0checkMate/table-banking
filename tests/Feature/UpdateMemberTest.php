<?php

declare(strict_types=1);

use App\Actions\Members\UpdateMember;
use App\Enums\MemberStatus;
use App\Exceptions\MemberRejected;
use App\Models\Group;
use App\Models\Member;
use App\Models\Scopes\GroupScope;
use App\Support\CurrentGroup;

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
});

it('updates the name and stores the phone in E.164 form', function () {
    $member = Member::factory()->for($this->group)->create(['name' => 'Old Name', 'phone' => '+254700000001']);

    app(UpdateMember::class)->handle($member, 'New Name', '0712 345 678');

    $fresh = $member->fresh();
    expect($fresh->name)->toBe('New Name')
        ->and($fresh->phone)->toBe('+254712345678');
});

it('lets a member without a phone receive one', function () {
    $member = Member::factory()->for($this->group)->create(['phone' => null]);

    app(UpdateMember::class)->handle($member, $member->name, '0712345678');

    expect($member->fresh()->phone)->toBe('+254712345678');
});

it('trims the name', function () {
    $member = Member::factory()->for($this->group)->create();

    app(UpdateMember::class)->handle($member, '  Jane Wanjiru  ', '0712345678');

    expect($member->fresh()->name)->toBe('Jane Wanjiru');
});

it('accepts the member\'s own current phone', function () {
    $member = Member::factory()->for($this->group)->create(['phone' => '+254712345678']);

    app(UpdateMember::class)->handle($member, 'Renamed', '0712345678');

    expect($member->fresh()->name)->toBe('Renamed')
        ->and($member->fresh()->phone)->toBe('+254712345678');
});

it('rejects a blank name', function () {
    $member = Member::factory()->for($this->group)->create();

    expect(fn () => app(UpdateMember::class)->handle($member, '   ', '0712345678'))
        ->toThrow(MemberRejected::class, 'name');
});

it('rejects a phone that cannot be normalised', function () {
    $member = Member::factory()->for($this->group)->create();

    expect(fn () => app(UpdateMember::class)->handle($member, 'Jane', 'not-a-phone'))
        ->toThrow(MemberRejected::class, 'phone');
});

it('rejects a phone that belongs to another member of the group', function () {
    Member::factory()->for($this->group)->create(['phone' => '+254712345678']);
    $member = Member::factory()->for($this->group)->create(['phone' => '+254700000001']);

    expect(fn () => app(UpdateMember::class)->handle($member, 'Jane', '0712 345 678'))
        ->toThrow(MemberRejected::class, 'phone');

    expect($member->fresh()->phone)->toBe('+254700000001');
});

it('rejects a phone that belongs to an exited member of the group', function () {
    Member::factory()->for($this->group)->create([
        'phone' => '+254712345678',
        'status' => MemberStatus::Exited,
    ]);
    $member = Member::factory()->for($this->group)->create(['phone' => '+254700000001']);

    expect(fn () => app(UpdateMember::class)->handle($member, 'Jane', '0712345678'))
        ->toThrow(MemberRejected::class, 'phone');
});

it('allows a phone that is used by a member of another group', function () {
    Member::factory()->create(['phone' => '+254712345678']);
    $member = Member::factory()->for($this->group)->create(['phone' => '+254700000001']);

    app(UpdateMember::class)->handle($member, 'Jane', '0712345678');

    expect($member->fresh()->phone)->toBe('+254712345678');
});

it('rejects a member who belongs to another group', function () {
    $outsider = Member::factory()->create(['phone' => '+254700000009']);

    expect(fn () => app(UpdateMember::class)->handle($outsider, 'Jane', '0712345678'))
        ->toThrow(MemberRejected::class, 'current group');

    $unchanged = Member::query()
        ->withoutGlobalScope(GroupScope::class)
        ->find($outsider->id);
    expect($unchanged->phone)->toBe('+254700000009');
});

it('leaves status and joined date untouched', function () {
    $member = Member::factory()->for($this->group)->create([
        'status' => MemberStatus::Exited,
        'joined_on' => '2025-01-15',
    ]);

    app(UpdateMember::class)->handle($member, 'Jane', '0712345678');

    $fresh = $member->fresh();
    expect($fresh->status)->toBe(MemberStatus::Exited)
        ->and($fresh->joined_on->toDateString())->toBe('2025-01-15');
});

it('requires a current group', function () {
    $member = Member::factory()->for($this->group)->create();
    app(CurrentGroup::class)->forget();

    expect(fn () => app(UpdateMember::class)->handle($member, 'Jane', '0712345678'))
        ->toThrow(LogicException::class);
});
