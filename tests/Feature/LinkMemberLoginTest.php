<?php

declare(strict_types=1);

use App\Actions\Members\LinkMemberLogin;
use App\Enums\MemberStatus;
use App\Exceptions\MemberRejected;
use App\Models\Group;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
});

it('links a member to a registered user by email and changes nothing else', function () {
    $user = User::factory()->create(['email' => 'jane@example.com']);
    $member = Member::factory()->for($this->group)->create([
        'user_id' => null,
        'name' => 'Jane Wanjiru',
        'phone' => '+254712345678',
    ]);

    $linked = app(LinkMemberLogin::class)->handle($member, 'jane@example.com');

    $fresh = $member->fresh();
    expect($linked->user_id)->toBe($user->id)
        ->and($fresh->user_id)->toBe($user->id)
        ->and($fresh->name)->toBe('Jane Wanjiru')
        ->and($fresh->phone)->toBe('+254712345678')
        ->and($fresh->status)->toBe(MemberStatus::Active);
});

it('matches the email case-insensitively after trimming', function () {
    $user = User::factory()->create(['email' => 'jane@example.com']);
    $member = Member::factory()->for($this->group)->create(['user_id' => null]);

    app(LinkMemberLogin::class)->handle($member, '  Jane@Example.COM ');

    expect($member->fresh()->user_id)->toBe($user->id);
});

it('refuses an unregistered email with the generic message', function () {
    $member = Member::factory()->for($this->group)->create(['user_id' => null]);

    expect(fn () => app(LinkMemberLogin::class)->handle($member, 'nobody@example.com'))
        ->toThrow(MemberRejected::class, 'account');

    expect($member->fresh()->user_id)->toBeNull();
});

it('refuses a blank email with the generic message', function () {
    $member = Member::factory()->for($this->group)->create(['user_id' => null]);

    expect(fn () => app(LinkMemberLogin::class)->handle($member, '   '))
        ->toThrow(MemberRejected::class, 'account');
});

it('refuses a user who already holds a member record in this group', function () {
    $user = User::factory()->create(['email' => 'jane@example.com']);
    Member::factory()->for($this->group)->create(['user_id' => $user->id]);
    $member = Member::factory()->for($this->group)->create(['user_id' => null]);

    expect(fn () => app(LinkMemberLogin::class)->handle($member, 'jane@example.com'))
        ->toThrow(MemberRejected::class, 'account');

    expect($member->fresh()->user_id)->toBeNull();
});

it('gives the same message for an unregistered email and a user already in the group', function () {
    $user = User::factory()->create(['email' => 'jane@example.com']);
    Member::factory()->for($this->group)->create(['user_id' => $user->id]);
    $member = Member::factory()->for($this->group)->create(['user_id' => null]);

    $attempt = function (string $email) use ($member): string {
        try {
            app(LinkMemberLogin::class)->handle($member, $email);
        } catch (MemberRejected $e) {
            return $e->getMessage();
        }

        return 'no exception';
    };

    expect($attempt('nobody@example.com'))->toContain('account')
        ->and($attempt('jane@example.com'))->toBe($attempt('nobody@example.com'));
});

it('accepts a user who is a member of a different group', function () {
    $user = User::factory()->create(['email' => 'jane@example.com']);
    Member::factory()->create(['user_id' => $user->id]);
    $member = Member::factory()->for($this->group)->create(['user_id' => null]);

    app(LinkMemberLogin::class)->handle($member, 'jane@example.com');

    expect($member->fresh()->user_id)->toBe($user->id);
});

it('refuses a member who already has a login linked', function () {
    $existing = User::factory()->create();
    User::factory()->create(['email' => 'jane@example.com']);
    $member = Member::factory()->for($this->group)->create(['user_id' => $existing->id]);

    expect(fn () => app(LinkMemberLogin::class)->handle($member, 'jane@example.com'))
        ->toThrow(MemberRejected::class, 'already');

    expect($member->fresh()->user_id)->toBe($existing->id);
});

it('refuses an exited member', function () {
    User::factory()->create(['email' => 'jane@example.com']);
    $member = Member::factory()->for($this->group)->create([
        'user_id' => null,
        'status' => MemberStatus::Exited,
    ]);

    expect(fn () => app(LinkMemberLogin::class)->handle($member, 'jane@example.com'))
        ->toThrow(MemberRejected::class, 'exited');
});

it('refuses a member of another group', function () {
    User::factory()->create(['email' => 'jane@example.com']);
    $other = Group::factory()->create();
    $member = Member::factory()->for($other)->create(['user_id' => null]);

    expect(fn () => app(LinkMemberLogin::class)->handle($member, 'jane@example.com'))
        ->toThrow(MemberRejected::class, 'current group');
});

it('requires a current group', function () {
    $member = Member::factory()->for($this->group)->create(['user_id' => null]);
    app(CurrentGroup::class)->forget();

    expect(fn () => app(LinkMemberLogin::class)->handle($member, 'jane@example.com'))
        ->toThrow(LogicException::class);
});

it('does not assign any role when linking', function () {
    User::factory()->create(['email' => 'jane@example.com']);
    $member = Member::factory()->for($this->group)->create(['user_id' => null]);

    app(LinkMemberLogin::class)->handle($member, 'jane@example.com');

    expect(DB::table('model_has_roles')->count())->toBe(0);
});
