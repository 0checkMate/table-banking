<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Enums\LoanStatus;
use App\Models\Group;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

/**
 * A group with a borrower, a treasurer and one loan with a single installment
 * (principal due 100000, interest due 10000 minor units).
 *
 * @return array{0: Group, 1: Loan, 2: User, 3: User, 4: Member}
 */
function repaymentHttpContext(
    LoanStatus $status = LoanStatus::Disbursed,
    GroupRole $borrowerRole = GroupRole::Member,
): array {
    $group = Group::factory()->create();

    $borrowerUser = User::factory()->create();
    $borrower = Member::factory()->for($group)->create(['user_id' => $borrowerUser->id]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $borrowerUser->assignRole($borrowerRole->value);

    $treasurer = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $treasurer->id]);
    $treasurer->assignRole(GroupRole::Treasurer->value);

    $loan = Loan::factory()->create([
        'member_id' => $borrower->id,
        'principal' => 100000,
        'term_months' => 1,
        'status' => $status->value,
        'disbursed_on' => $status === LoanStatus::Disbursed ? now() : null,
    ]);
    LoanInstallment::factory()->create([
        'loan_id' => $loan->id,
        'sequence' => 1,
        'principal_due' => 100000,
        'interest_due' => 10000,
    ]);

    return [$group, $loan, $borrowerUser, $treasurer, $borrower];
}

function repaymentHttpPayload(array $overrides = []): array
{
    return array_merge([
        'amount' => '500.00',
        'occurred_on' => now()->format('Y-m-d'),
        'reference' => 'QWE123ABC4',
    ], $overrides);
}

it('redirects a guest to the login page', function () {
    $this->post('/loans/1/repayments', repaymentHttpPayload())->assertRedirect(route('login'));
});

it('forbids a user who lacks the record repayment permission', function () {
    [$group, $loan] = repaymentHttpContext();

    $secretary = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $secretary->id]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $secretary->assignRole(GroupRole::Secretary->value);

    $this->actingAs($secretary)
        ->post("/loans/{$loan->id}/repayments", repaymentHttpPayload())
        ->assertForbidden();

    $this->assertDatabaseCount('ledger_entries', 0);
});

it('lets a treasurer record a repayment', function () {
    [, $loan, , $treasurer, $borrower] = repaymentHttpContext();

    $this->actingAs($treasurer)
        ->post("/loans/{$loan->id}/repayments", repaymentHttpPayload())
        ->assertRedirect(route('loans.show', $loan))
        ->assertSessionHas('banner', 'Repayment recorded.');

    $this->assertDatabaseHas('ledger_entries', [
        'loan_id' => $loan->id,
        'member_id' => $borrower->id,
        'type' => LedgerEntryType::Repayment->value,
        'direction' => LedgerDirection::In->value,
        'amount' => 50000,
        'reference' => 'QWE123ABC4',
        'recorded_by' => $treasurer->id,
    ]);
    $this->assertDatabaseHas('repayment_allocations', [
        'interest_paid' => 10000,
        'principal_paid' => 40000,
    ]);
    $this->assertDatabaseHas('loans', ['id' => $loan->id, 'status' => LoanStatus::Disbursed->value]);
});

it('closes the loan when the payment settles the total owed', function () {
    [, $loan, , $treasurer] = repaymentHttpContext();

    $this->actingAs($treasurer)
        ->post("/loans/{$loan->id}/repayments", repaymentHttpPayload(['amount' => '1100.00']))
        ->assertRedirect(route('loans.show', $loan));

    $this->assertDatabaseHas('loans', ['id' => $loan->id, 'status' => LoanStatus::Closed->value]);
});

it('returns an invalid amount as a validation error on the amount field', function () {
    [, $loan, , $treasurer] = repaymentHttpContext();

    $this->actingAs($treasurer)
        ->post("/loans/{$loan->id}/repayments", repaymentHttpPayload(['amount' => '0']))
        ->assertSessionHasErrors('amount');

    $this->assertDatabaseCount('ledger_entries', 0);
});

it('returns a recorder who is the borrower as a validation error', function () {
    [, $loan, $borrowerUser] = repaymentHttpContext(borrowerRole: GroupRole::Treasurer);

    $this->actingAs($borrowerUser)
        ->post("/loans/{$loan->id}/repayments", repaymentHttpPayload())
        ->assertSessionHasErrors('repayment');

    $this->assertDatabaseCount('ledger_entries', 0);
});

it('returns an overpayment as a validation error', function () {
    [, $loan, , $treasurer] = repaymentHttpContext();

    $this->actingAs($treasurer)
        ->post("/loans/{$loan->id}/repayments", repaymentHttpPayload(['amount' => '1100.01']))
        ->assertSessionHasErrors('repayment');

    $this->assertDatabaseCount('ledger_entries', 0);
});

it('returns a loan that is not disbursed as a validation error', function () {
    [, $loan, , $treasurer] = repaymentHttpContext(status: LoanStatus::Approved);

    $this->actingAs($treasurer)
        ->post("/loans/{$loan->id}/repayments", repaymentHttpPayload())
        ->assertSessionHasErrors('repayment');

    $this->assertDatabaseCount('ledger_entries', 0);
});

it('rejects a duplicate repayment reference', function () {
    [, $loan, , $treasurer] = repaymentHttpContext();

    $this->actingAs($treasurer)->post("/loans/{$loan->id}/repayments", repaymentHttpPayload());
    $this->actingAs($treasurer)
        ->post("/loans/{$loan->id}/repayments", repaymentHttpPayload(['amount' => '100.00']))
        ->assertSessionHasErrors('repayment');

    $this->assertDatabaseCount('ledger_entries', 1);
});

it('returns not found for a loan in another group', function () {
    [, , , $treasurer] = repaymentHttpContext();
    $foreign = Loan::factory()->create();

    $this->actingAs($treasurer)
        ->post("/loans/{$foreign->id}/repayments", repaymentHttpPayload())
        ->assertNotFound();

    $this->assertDatabaseCount('ledger_entries', 0);
});
