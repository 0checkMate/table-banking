<?php

declare(strict_types=1);

use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Models\Group;
use App\Models\LedgerEntry;
use App\Models\Member;
use App\Models\User;
use App\Services\Ledger\CashPosition;
use App\Support\CurrentGroup;

beforeEach(function () {
    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
    $this->member = Member::factory()->for($this->group)->create();
    $this->recorder = User::factory()->create();
});

function cashPositionEntry(Member $member, User $recorder, LedgerDirection $direction, int $amount): void
{
    LedgerEntry::create([
        'member_id' => $member->id,
        'type' => $direction === LedgerDirection::In ? LedgerEntryType::Contribution : LedgerEntryType::Disbursement,
        'direction' => $direction,
        'amount' => $amount,
        'reference' => null,
        'occurred_on' => now()->toDateString(),
        'recorded_by' => $recorder->id,
    ]);
}

it('reports zero for a group with no ledger entries', function () {
    expect(app(CashPosition::class)->balance())->toBe(0);
});

it('is inflows minus outflows', function () {
    cashPositionEntry($this->member, $this->recorder, LedgerDirection::In, 500000);
    cashPositionEntry($this->member, $this->recorder, LedgerDirection::In, 200000);
    cashPositionEntry($this->member, $this->recorder, LedgerDirection::Out, 150000);

    expect(app(CashPosition::class)->balance())->toBe(550000);
});

it('counts only the current group\'s entries', function () {
    cashPositionEntry($this->member, $this->recorder, LedgerDirection::In, 500000);

    $other = Group::factory()->create();
    app(CurrentGroup::class)->set($other);
    $otherMember = Member::factory()->for($other)->create();
    cashPositionEntry($otherMember, $this->recorder, LedgerDirection::In, 999999);

    app(CurrentGroup::class)->set($this->group);

    expect(app(CashPosition::class)->balance())->toBe(500000);
});
