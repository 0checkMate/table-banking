<?php

declare(strict_types=1);

use App\Enums\ApprovalDecision;
use App\Enums\LoanStatus;
use App\Models\Group;
use App\Models\Loan;
use App\Models\LoanApproval;
use App\Models\Member;
use App\Models\Scopes\GroupScope;
use App\Models\User;
use Database\Seeders\DemoSeeder;

it('creates the demo group with a role-named user and linked member for each role', function () {
    app(DemoSeeder::class)->run();

    $group = Group::query()->where('name', 'Demo Chama')->firstOrFail();

    $expected = [
        'Demo Admin' => 'admin@demo.test',
        'Demo Treasurer' => 'treasurer@demo.test',
        'Demo Secretary' => 'secretary@demo.test',
        'Demo Member' => 'member@demo.test',
        'Demo Member Two' => 'member2@demo.test',
    ];

    foreach ($expected as $name => $email) {
        $user = User::query()->where('email', $email)->firstOrFail();
        $member = Member::withoutGlobalScope(GroupScope::class)
            ->where('user_id', $user->id)
            ->firstOrFail();

        expect($user->name)->toBe($name)
            ->and($member->name)->toBe($name)
            ->and($member->group_id)->toBe($group->id);
    }
});

it('seeds loans in the requested, approved, disbursed and closed states', function () {
    app(DemoSeeder::class)->run();

    $statuses = Loan::withoutGlobalScope(GroupScope::class)
        ->get()
        ->map(fn (Loan $loan): string => $loan->status->value)
        ->all();

    expect($statuses)
        ->toContain(LoanStatus::Requested->value)
        ->toContain(LoanStatus::Approved->value)
        ->toContain(LoanStatus::Disbursed->value)
        ->toContain(LoanStatus::Closed->value);
});

it('never shows an approved, disbursed or closed loan with fewer approvals than the group requires', function () {
    app(DemoSeeder::class)->run();

    $required = (int) Group::query()->where('name', 'Demo Chama')->firstOrFail()->approvals_required;

    $loans = Loan::withoutGlobalScope(GroupScope::class)
        ->whereIn('status', [
            LoanStatus::Approved->value,
            LoanStatus::Disbursed->value,
            LoanStatus::Closed->value,
        ])
        ->get();

    expect($loans)->not->toBeEmpty();

    foreach ($loans as $loan) {
        $approved = LoanApproval::withoutGlobalScope(GroupScope::class)
            ->where('loan_id', $loan->id)
            ->where('decision', ApprovalDecision::Approved->value)
            ->count();

        expect($approved)->toBeGreaterThanOrEqual($required);
    }
});

it('refuses to run in the production environment', function () {
    $this->app['env'] = 'production';

    expect(fn () => app(DemoSeeder::class)->run())
        ->toThrow(RuntimeException::class, 'production');

    expect(User::query()->count())->toBe(0);
});

it('refuses to run twice', function () {
    app(DemoSeeder::class)->run();

    expect(fn () => app(DemoSeeder::class)->run())
        ->toThrow(RuntimeException::class, 'already');
});
