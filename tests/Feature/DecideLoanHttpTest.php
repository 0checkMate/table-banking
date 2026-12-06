<?php

declare(strict_types=1);

use App\Actions\Ledger\RecordContribution;
use App\Enums\ApprovalDecision;
use App\Enums\GroupRole;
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
 * A group with a requested loan, a borrower holding $borrowerRole, and two
 * eligible approvers (treasurer and secretary). The borrower has savings of
 * 100000, so the limit is 300000.
 *
 * @return array{0: Group, 1: Loan, 2: User, 3: User, 4: User}
 */
function decideLoanHttpContext(GroupRole $borrowerRole = GroupRole::Member, int $principal = 50000): array
{
    $group = Group::factory()->create();
    $group->forceFill(['loan_limit_multiplier' => 3, 'approvals_required' => 2])->save();

    $borrowerUser = User::factory()->create();
    $borrower = Member::factory()->for($group)->create(['user_id' => $borrowerUser->id]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $borrowerUser->assignRole($borrowerRole->value);

    $treasurer = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $treasurer->id]);
    $treasurer->assignRole(GroupRole::Treasurer->value);

    $secretary = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $secretary->id]);
    $secretary->assignRole(GroupRole::Secretary->value);

    app(CurrentGroup::class)->set($group);
    app(RecordContribution::class)->handle($borrower, 100000 * 100, now(), $borrowerUser, null);
    $loan = Loan::factory()->create(['member_id' => $borrower->id, 'principal' => $principal * 100]);
    app(CurrentGroup::class)->forget();

    return [$group, $loan, $borrowerUser, $treasurer, $secretary];
}

/**
 * @return array<string, string>
 */
function decideLoanHttpPayload(ApprovalDecision $decision): array
{
    return ['decision' => $decision->value];
}

it('redirects a guest to the login page', function () {
    $this->post('/loans/1/decision', [])->assertRedirect(route('login'));
});

it('forbids a user who lacks the approve permission', function () {
    [, $loan, $borrowerUser] = decideLoanHttpContext();

    $this->actingAs($borrowerUser)
        ->post("/loans/{$loan->id}/decision", decideLoanHttpPayload(ApprovalDecision::Approved))
        ->assertForbidden();

    $this->assertDatabaseCount('loan_approvals', 0);
});

it('records one approval without approving the loan before the quorum', function () {
    [, $loan, , $treasurer] = decideLoanHttpContext();

    $this->actingAs($treasurer)
        ->post("/loans/{$loan->id}/decision", decideLoanHttpPayload(ApprovalDecision::Approved))
        ->assertRedirect(route('loans.index'))
        ->assertSessionHas('banner');

    $this->assertDatabaseHas('loan_approvals', [
        'loan_id' => $loan->id,
        'approver_user_id' => $treasurer->id,
        'decision' => ApprovalDecision::Approved->value,
    ]);
    $this->assertDatabaseHas('loans', ['id' => $loan->id, 'status' => LoanStatus::Requested->value]);
});

it('approves the loan when the quorum is reached', function () {
    [, $loan, , $treasurer, $secretary] = decideLoanHttpContext();

    $this->actingAs($treasurer)
        ->post("/loans/{$loan->id}/decision", decideLoanHttpPayload(ApprovalDecision::Approved));
    $this->actingAs($secretary)
        ->post("/loans/{$loan->id}/decision", decideLoanHttpPayload(ApprovalDecision::Approved));

    $this->assertDatabaseCount('loan_approvals', 2);
    $this->assertDatabaseHas('loans', ['id' => $loan->id, 'status' => LoanStatus::Approved->value]);
});

it('rejects the loan on a single rejection', function () {
    [, $loan, , $treasurer] = decideLoanHttpContext();

    $this->actingAs($treasurer)
        ->post("/loans/{$loan->id}/decision", decideLoanHttpPayload(ApprovalDecision::Rejected))
        ->assertRedirect(route('loans.index'));

    $this->assertDatabaseHas('loans', ['id' => $loan->id, 'status' => LoanStatus::Rejected->value]);
});

it('returns a borrower voting on their own loan as a validation error', function () {
    [, $loan, $borrowerUser] = decideLoanHttpContext(GroupRole::Treasurer);

    $this->actingAs($borrowerUser)
        ->post("/loans/{$loan->id}/decision", decideLoanHttpPayload(ApprovalDecision::Approved))
        ->assertSessionHasErrors('decision');

    $this->assertDatabaseCount('loan_approvals', 0);
});

it('returns a second vote by the same approver as a validation error', function () {
    [, $loan, , $treasurer] = decideLoanHttpContext();

    $this->actingAs($treasurer)
        ->post("/loans/{$loan->id}/decision", decideLoanHttpPayload(ApprovalDecision::Approved));
    $this->actingAs($treasurer)
        ->post("/loans/{$loan->id}/decision", decideLoanHttpPayload(ApprovalDecision::Approved))
        ->assertSessionHasErrors('decision');

    $this->assertDatabaseCount('loan_approvals', 1);
});

it('returns an approval that would exceed the limit as a validation error', function () {
    [, $loan, , $treasurer] = decideLoanHttpContext(principal: 400000);

    $this->actingAs($treasurer)
        ->post("/loans/{$loan->id}/decision", decideLoanHttpPayload(ApprovalDecision::Approved))
        ->assertSessionHasErrors('decision');

    $this->assertDatabaseCount('loan_approvals', 0);
});

it('rejects an invalid decision value', function (string $value) {
    [, $loan, , $treasurer] = decideLoanHttpContext();

    $this->actingAs($treasurer)
        ->post("/loans/{$loan->id}/decision", ['decision' => $value])
        ->assertSessionHasErrors('decision');

    $this->assertDatabaseCount('loan_approvals', 0);
})->with(['maybe', '']);

it('returns not found for a loan in another group', function () {
    [, , , $treasurer] = decideLoanHttpContext();
    $foreign = Loan::factory()->create();

    $this->actingAs($treasurer)
        ->post("/loans/{$foreign->id}/decision", decideLoanHttpPayload(ApprovalDecision::Approved))
        ->assertNotFound();

    $this->assertDatabaseCount('loan_approvals', 0);
});
