<?php

declare(strict_types=1);

use App\Enums\InterestMethod;
use App\Enums\LoanStatus;
use App\Models\Group;
use App\Models\Loan;
use App\Models\Member;
use App\Support\CurrentGroup;

beforeEach(function () {
    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
    $this->member = Member::factory()->for($this->group)->create();
});

it('creates a loan in the current group with integer minor units and a terms snapshot', function () {
    $loan = Loan::factory()->create(['member_id' => $this->member->id]);

    expect($loan->group_id)->toBe($this->group->id)
        ->and($loan->principal)->toBeInt()
        ->and($loan->interest_method)->toBe(InterestMethod::Flat)
        ->and($loan->interest_rate_bps)->toBeInt()
        ->and($loan->status)->toBe(LoanStatus::Requested);
});

it('hides loans that belong to another group', function () {
    $foreignMember = Member::factory()->for(Group::factory()->create())->create();
    Loan::factory()->create(['member_id' => $foreignMember->id]);

    expect(Loan::query()->count())->toBe(0);
});

it('keeps tenant and lifecycle columns out of mass assignment', function () {
    expect((new Loan)->getFillable())
        ->not->toContain('group_id')
        ->not->toContain('status')
        ->not->toContain('approved_at')
        ->not->toContain('disbursed_on');
});
