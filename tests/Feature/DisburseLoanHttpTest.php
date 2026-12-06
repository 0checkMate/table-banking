<?php

declare(strict_types=1);

use App\Actions\Ledger\RecordContribution;
use App\Enums\GroupRole;
use App\Enums\LedgerDirection;
use App\Enums\LedgerEntryType;
use App\Enums\LoanStatus;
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
 * A group holding cash of 100000 (the borrower's contribution), a treasurer,
 * and one loan for the borrower. The loan limit is 300000.
 *
 * @return array{0: Group, 1: Loan, 2: User, 3: User, 4: Member}
 */
function disburseLoanHttpContext(
    int $principal = 50000,
    LoanStatus $status = LoanStatus::Approved,
    GroupRole $borrowerRole = GroupRole::Member,
): array {
    $group = Group::factory()->create();
    $group->forceFill(['loan_limit_multiplier' => 3, 'approvals_required' => 2])->save();

    $borrowerUser = User::factory()->create();
    $borrower = Member::factory()->for($group)->create(['user_id' => $borrowerUser->id]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $borrowerUser->assignRole($borrowerRole->value);

    $treasurer = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $treasurer->id]);
    $treasurer->assignRole(GroupRole::Treasurer->value);

    app(CurrentGroup::class)->set($group);
    app(RecordContribution::class)->handle($borrower, 100000 * 100, now(), $borrowerUser, null);
    $loan = Loan::factory()->create([
        'member_id' => $borrower->id,
        'principal' => $principal * 100,
        'status' => $status->value,
        'approved_at' => $status === LoanStatus::Approved ? now() : null,
    ]);
    app(CurrentGroup::class)->forget();

    return [$group, $loan, $borrowerUser, $treasurer, $borrower];
}

it('redirects a guest to the login page', function () {
    $this->post('/loans/1/disbursement')->assertRedirect(route('login'));
});

it('forbids a user who lacks the disburse permission', function () {
    [$group, $loan] = disburseLoanHttpContext();

    $secretary = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $secretary->id]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $secretary->assignRole(GroupRole::Secretary->value);

    $this->actingAs($secretary)
        ->post("/loans/{$loan->id}/disbursement")
        ->assertForbidden();

    $this->assertDatabaseHas('loans', ['id' => $loan->id, 'status' => LoanStatus::Approved->value]);
    $this->assertDatabaseCount('ledger_entries', 1);
});

it('lets a treasurer disburse an approved loan', function () {
    [, $loan, , $treasurer, $borrower] = disburseLoanHttpContext();

    $this->actingAs($treasurer)
        ->post("/loans/{$loan->id}/disbursement")
        ->assertRedirect(route('loans.index'))
        ->assertSessionHas('banner');

    $this->assertDatabaseHas('loans', ['id' => $loan->id, 'status' => LoanStatus::Disbursed->value]);
    $this->assertDatabaseHas('ledger_entries', [
        'loan_id' => $loan->id,
        'member_id' => $borrower->id,
        'type' => LedgerEntryType::Disbursement->value,
        'direction' => LedgerDirection::Out->value,
        'amount' => 5000000,
        'recorded_by' => $treasurer->id,
    ]);
    $this->assertDatabaseCount('loan_installments', $loan->term_months);
});

it('returns a treasurer disbursing their own loan as a validation error', function () {
    [, $loan, $borrowerUser] = disburseLoanHttpContext(borrowerRole: GroupRole::Treasurer);

    $this->actingAs($borrowerUser)
        ->post("/loans/{$loan->id}/disbursement")
        ->assertSessionHasErrors('disbursement');

    $this->assertDatabaseHas('loans', ['id' => $loan->id, 'status' => LoanStatus::Approved->value]);
    $this->assertDatabaseCount('ledger_entries', 1);
});

it('returns a loan that is not approved as a validation error', function () {
    [, $loan, , $treasurer] = disburseLoanHttpContext(status: LoanStatus::Requested);

    $this->actingAs($treasurer)
        ->post("/loans/{$loan->id}/disbursement")
        ->assertSessionHasErrors('disbursement');

    $this->assertDatabaseHas('loans', ['id' => $loan->id, 'status' => LoanStatus::Requested->value]);
    $this->assertDatabaseCount('ledger_entries', 1);
});

it('returns insufficient group cash as a validation error', function () {
    [, $loan, , $treasurer] = disburseLoanHttpContext(principal: 150000);

    $this->actingAs($treasurer)
        ->post("/loans/{$loan->id}/disbursement")
        ->assertSessionHasErrors('disbursement');

    $this->assertDatabaseHas('loans', ['id' => $loan->id, 'status' => LoanStatus::Approved->value]);
    $this->assertDatabaseCount('ledger_entries', 1);
});

it('does not disburse twice when the request is submitted twice', function () {
    [, $loan, , $treasurer] = disburseLoanHttpContext();

    $this->actingAs($treasurer)->post("/loans/{$loan->id}/disbursement");
    $this->actingAs($treasurer)
        ->post("/loans/{$loan->id}/disbursement")
        ->assertSessionHasErrors('disbursement');

    $this->assertDatabaseCount('ledger_entries', 2);
    $this->assertDatabaseCount('loan_installments', $loan->term_months);
});

it('returns not found for a loan in another group', function () {
    [, , , $treasurer] = disburseLoanHttpContext();
    $foreign = Loan::factory()->create();

    $this->actingAs($treasurer)
        ->post("/loans/{$foreign->id}/disbursement")
        ->assertNotFound();

    $this->assertDatabaseCount('ledger_entries', 1);
});
