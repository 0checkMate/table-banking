<?php

declare(strict_types=1);

use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Enums\LoanStatus;
use App\Models\Group;
use App\Models\LedgerEntry;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Member;
use App\Models\User;
use App\Services\Members\MemberStatement;
use App\Support\CurrentGroup;

function memberStatementEntry(Member $member, int $recordedBy, array $overrides = []): LedgerEntry
{
    return LedgerEntry::create(array_merge([
        'member_id' => $member->id,
        'type' => LedgerEntryType::from('contribution'),
        'direction' => LedgerDirection::from('in'),
        'amount' => 1000,
        'reference' => null,
        'occurred_on' => '2026-12-01',
        'recorded_by' => $recordedBy,
    ], $overrides));
}

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    $this->group = Group::factory()->create();
    app(CurrentGroup::class)->set($this->group);
    $this->member = Member::factory()->for($this->group)->create(['name' => 'Wanjiru Test']);
    $this->recorder = User::factory()->create();
});

it('returns exactly the agreed top-level keys', function () {
    $statement = app(MemberStatement::class)->for($this->member);

    expect(array_keys($statement))->toBe(['member_name', 'currency', 'entries', 'loans']);
});

it('returns the member name and the group currency', function () {
    $statement = app(MemberStatement::class)->for($this->member);

    expect($statement['member_name'])->toBe('Wanjiru Test')
        ->and($statement['currency'])->toBe('KES');
});

it('returns empty lists for a member with no activity', function () {
    $statement = app(MemberStatement::class)->for($this->member);

    expect($statement['entries'])->toBe([])
        ->and($statement['loans'])->toBe([]);
});

it('lists only the entries of the member', function () {
    $other = Member::factory()->for($this->group)->create();
    memberStatementEntry($this->member, $this->recorder->id, ['reference' => 'MINE']);
    memberStatementEntry($other, $this->recorder->id, ['reference' => 'OTHERS']);

    $statement = app(MemberStatement::class)->for($this->member);

    expect(array_column($statement['entries'], 'reference'))->toBe(['MINE']);
});

it('orders entries by date and then by id', function () {
    memberStatementEntry($this->member, $this->recorder->id, ['reference' => 'late-first', 'occurred_on' => '2026-12-05']);
    memberStatementEntry($this->member, $this->recorder->id, ['reference' => 'early', 'occurred_on' => '2026-12-01']);
    memberStatementEntry($this->member, $this->recorder->id, ['reference' => 'late-second', 'occurred_on' => '2026-12-05']);

    $statement = app(MemberStatement::class)->for($this->member);

    expect(array_column($statement['entries'], 'reference'))->toBe(['early', 'late-first', 'late-second']);
});

it('exposes only the agreed fields of an entry and never the recorder', function () {
    memberStatementEntry($this->member, $this->recorder->id, [
        'amount' => 2500,
        'reference' => 'MP123',
        'occurred_on' => '2026-12-03',
    ]);

    $row = app(MemberStatement::class)->for($this->member)['entries'][0];

    expect(array_keys($row))->toBe(['type', 'direction', 'amount', 'reference', 'occurred_on'])
        ->and($row['type'])->toBe(LedgerEntryType::from('contribution'))
        ->and($row['direction'])->toBe(LedgerDirection::from('in'))
        ->and($row['amount'])->toBe(2500)
        ->and($row['reference'])->toBe('MP123')
        ->and($row['occurred_on']->toDateString())->toBe('2026-12-03');
});

it('includes reversal entries', function () {
    $original = memberStatementEntry($this->member, $this->recorder->id, ['occurred_on' => '2026-12-01']);
    memberStatementEntry($this->member, $this->recorder->id, [
        'type' => LedgerEntryType::from('reversal'),
        'direction' => LedgerDirection::from('out'),
        'reverses_entry_id' => $original->id,
        'occurred_on' => '2026-12-02',
    ]);

    $types = array_map(
        fn (array $row) => $row['type']->value,
        app(MemberStatement::class)->for($this->member)['entries'],
    );

    expect($types)->toBe(['contribution', 'reversal']);
});

it('shows no balance for a loan that has not been disbursed', function (string $status) {
    Loan::factory()->create([
        'member_id' => $this->member->id,
        'status' => LoanStatus::from($status),
    ]);

    $loans = app(MemberStatement::class)->for($this->member)['loans'];

    expect($loans)->toHaveCount(1)
        ->and($loans[0]['total_remaining'])->toBeNull();
})->with(['requested', 'approved', 'rejected']);

it('shows a zero balance for a closed loan', function () {
    Loan::factory()->create([
        'member_id' => $this->member->id,
        'status' => LoanStatus::from('closed'),
    ]);

    $loans = app(MemberStatement::class)->for($this->member)['loans'];

    expect($loans)->toHaveCount(1)
        ->and($loans[0]['total_remaining'])->toBe(0);
});

it('takes the balance of a disbursed loan from the loan balance service', function () {
    $loan = Loan::factory()->create([
        'member_id' => $this->member->id,
        'status' => LoanStatus::from('disbursed'),
    ]);
    LoanInstallment::factory()->create(['loan_id' => $loan->id, 'sequence' => 1]);

    $loans = app(MemberStatement::class)->for($this->member)['loans'];

    expect($loans)->toHaveCount(1)
        ->and($loans[0]['total_remaining'])->toBe(18334);
});

it('exposes only the agreed fields of a loan', function () {
    $loan = Loan::factory()->create([
        'member_id' => $this->member->id,
        'status' => LoanStatus::from('requested'),
    ]);

    $row = app(MemberStatement::class)->for($this->member)['loans'][0];

    expect(array_keys($row))->toBe(['id', 'status', 'principal', 'term_months', 'total_remaining'])
        ->and($row['id'])->toBe($loan->id)
        ->and($row['status'])->toBe(LoanStatus::from('requested'))
        ->and($row['principal'])->toBe(100000)
        ->and($row['term_months'])->toBe(6);
});

it('lists only the loans of the member', function () {
    $other = Member::factory()->for($this->group)->create();
    $mine = Loan::factory()->create(['member_id' => $this->member->id, 'status' => LoanStatus::from('requested')]);
    Loan::factory()->create(['member_id' => $other->id, 'status' => LoanStatus::from('requested')]);

    $loans = app(MemberStatement::class)->for($this->member)['loans'];

    expect(array_column($loans, 'id'))->toBe([$mine->id]);
});

it('refuses a member of another group', function () {
    $stranger = Member::factory()->create();

    expect(app(MemberStatement::class)->for($this->member)['member_name'])->toBe('Wanjiru Test');
    expect(fn () => app(MemberStatement::class)->for($stranger))
        ->toThrow(DomainException::class, 'current group');
});

it('refuses when no current group is set', function () {
    app(CurrentGroup::class)->forget();

    expect(fn () => app(MemberStatement::class)->for($this->member))
        ->toThrow(DomainException::class, 'current group');
});
