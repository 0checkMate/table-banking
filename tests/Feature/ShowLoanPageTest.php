<?php

declare(strict_types=1);

use App\Actions\Loans\RecordRepayment;
use App\Enums\GroupRole;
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

function repaymentHistoryShowUser(Group $group, GroupRole $role): User
{
    $user = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $user->id]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $user->unsetRelation('roles');
    $user->unsetRelation('permissions');

    return $user;
}

/**
 * A group with a named borrower, a treasurer and one loan with a single
 * installment (principal due 100000, interest due 10000). When $paid is true,
 * 50000 has been repaid through the action (interest 10000, principal 40000).
 *
 * @return array{0: Group, 1: Loan, 2: User, 3: User}
 */
function repaymentHistoryShowContext(
    LoanStatus $status = LoanStatus::Disbursed,
    bool $withInstallment = true,
    bool $paid = true,
): array {
    $group = Group::factory()->create();

    $borrowerUser = User::factory()->create();
    $borrower = Member::factory()->for($group)->create([
        'user_id' => $borrowerUser->id,
        'name' => 'Wanjiru Borrower',
        'phone' => '+254712345678',
    ]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $borrowerUser->assignRole(GroupRole::Member->value);

    $treasurer = repaymentHistoryShowUser($group, GroupRole::Treasurer);

    $loan = Loan::factory()->create([
        'member_id' => $borrower->id,
        'principal' => 100000,
        'term_months' => 1,
        'status' => $status->value,
        'disbursed_on' => $status === LoanStatus::Disbursed ? now() : null,
    ]);

    if ($withInstallment) {
        LoanInstallment::factory()->create([
            'loan_id' => $loan->id,
            'sequence' => 1,
            'principal_due' => 100000,
            'interest_due' => 10000,
        ]);
    }

    if ($paid) {
        app(CurrentGroup::class)->set($group);
        app(RecordRepayment::class)->handle($loan, 50000, now(), $treasurer, 'QWE123ABC4');
        app(CurrentGroup::class)->forget();
    }

    return [$group, $loan, $borrowerUser, $treasurer];
}

it('redirects a guest to the login page', function () {
    $this->get('/loans/1')->assertRedirect(route('login'));
});

it('shows the repayment history to a treasurer with the derived figures', function () {
    [, $loan, , $treasurer] = repaymentHistoryShowContext();

    $this->actingAs($treasurer)
        ->get("/loans/{$loan->id}")
        ->assertOk()
        ->assertSee('Wanjiru Borrower')
        ->assertSee('1,000.00')
        ->assertSee('400.00')
        ->assertSee('600.00');
});

it('shows the repayment history to an admin', function () {
    [$group, $loan] = repaymentHistoryShowContext();
    $admin = repaymentHistoryShowUser($group, GroupRole::Admin);

    $this->actingAs($admin)
        ->get("/loans/{$loan->id}")
        ->assertOk()
        ->assertSee('600.00');
});

it('shows the borrower their own repayment history', function () {
    [, $loan, $borrowerUser] = repaymentHistoryShowContext();

    $this->actingAs($borrowerUser)
        ->get("/loans/{$loan->id}")
        ->assertOk()
        ->assertSee('600.00');
});

it('forbids a secretary', function () {
    [$group, $loan, , $treasurer] = repaymentHistoryShowContext();
    $secretary = repaymentHistoryShowUser($group, GroupRole::Secretary);

    $this->actingAs($treasurer)->get("/loans/{$loan->id}")->assertOk();
    $this->actingAs($secretary)->get("/loans/{$loan->id}")->assertForbidden();
});

it('forbids another member who is not the borrower', function () {
    [$group, $loan, , $treasurer] = repaymentHistoryShowContext();
    $other = repaymentHistoryShowUser($group, GroupRole::Member);

    $this->actingAs($treasurer)->get("/loans/{$loan->id}")->assertOk();
    $this->actingAs($other)->get("/loans/{$loan->id}")->assertForbidden();
});

it('returns not found for a loan in another group', function () {
    [, $loan, , $treasurer] = repaymentHistoryShowContext();
    $foreign = Loan::factory()->create();

    $this->actingAs($treasurer)->get("/loans/{$loan->id}")->assertOk();
    $this->actingAs($treasurer)->get("/loans/{$foreign->id}")->assertNotFound();
});

it('explains that a loan without installments has no schedule instead of showing zeros', function () {
    [, $loan, , $treasurer] = repaymentHistoryShowContext(
        status: LoanStatus::Approved,
        withInstallment: false,
        paid: false,
    );

    $this->actingAs($treasurer)
        ->get("/loans/{$loan->id}")
        ->assertOk()
        ->assertSee('Wanjiru Borrower')
        ->assertSee('This loan has no repayment schedule yet.');
});

it('does not expose the borrower phone number', function () {
    [, $loan, , $treasurer] = repaymentHistoryShowContext();

    $this->actingAs($treasurer)
        ->get("/loans/{$loan->id}")
        ->assertOk()
        ->assertSee('Wanjiru Borrower')
        ->assertDontSee('+254712345678');
});

it('states the total still owed in the summary above the schedule table', function () {
    [, $loan, , $treasurer] = repaymentHistoryShowContext();

    $this->actingAs($treasurer)
        ->get("/loans/{$loan->id}")
        ->assertOk()
        ->assertSeeInOrder(['Total still owed', '<table'], false);
});

it('does not show a total still owed for a loan without a schedule', function () {
    [, $loan, , $treasurer] = repaymentHistoryShowContext(
        status: LoanStatus::Approved,
        withInstallment: false,
        paid: false,
    );

    $this->actingAs($treasurer)
        ->get("/loans/{$loan->id}")
        ->assertOk()
        ->assertSee('This loan has no repayment schedule yet.')
        ->assertDontSee('Total still owed');
});
