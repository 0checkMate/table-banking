<?php

use App\Enums\ApprovalDecision;
use App\Enums\GroupRole;
use App\Enums\LoanStatus;
use App\Enums\MemberStatus;
use App\Models\Group;
use App\Models\Loan;
use App\Models\LoanApproval;
use App\Models\Member;
use App\Models\User;
use Spatie\Permission\PermissionRegistrar;

function loanListViewer(Group $group, GroupRole $role, string $name = 'Viewer Person'): User
{
    $user = User::factory()->create(['name' => $name]);
    Member::factory()->for($group)->create([
        'user_id' => $user->id,
        'name' => $name,
        'status' => MemberStatus::Active->value,
    ]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole($role->value);

    return $user->unsetRelation('roles')->unsetRelation('permissions');
}

function loanListLoan(
    Group $group,
    string $borrowerName,
    LoanStatus $status = LoanStatus::Requested,
    int $principal = 120000,
    int $term = 6,
    ?string $phone = null,
): Loan {
    $member = Member::factory()->for($group)->create(array_filter([
        'name' => $borrowerName,
        'phone' => $phone,
        'status' => MemberStatus::Active->value,
    ]));

    return Loan::factory()->create([
        'member_id' => $member->id,
        'principal' => $principal,
        'term_months' => $term,
        'status' => $status->value,
    ]);
}

function loanListApproval(Group $group, Loan $loan, string $approverName): LoanApproval
{
    $approver = User::factory()->create(['name' => $approverName]);

    return LoanApproval::factory()->create([
        'group_id' => $group->id,
        'loan_id' => $loan->id,
        'approver_user_id' => $approver->id,
        'decision' => ApprovalDecision::Approved->value,
        'decided_at' => now(),
    ]);
}

beforeEach(function () {
    $this->group = Group::factory()->create();
    $this->group->forceFill(['approvals_required' => 2])->save();
});

it('redirects guests to the login page', function () {
    $this->get(route('loans.index'))->assertRedirect(route('login'));
});

it('denies a user with no membership', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('loans.index'))->assertForbidden();
});

it('denies a user whose only membership has exited', function () {
    $user = User::factory()->create();
    Member::factory()->for($this->group)->create([
        'user_id' => $user->id,
        'status' => MemberStatus::Exited->value,
    ]);

    $this->actingAs($user)->get(route('loans.index'))->assertForbidden();
});

it('shows a plain member the borrower, principal and term of another member\'s loan', function () {
    loanListLoan($this->group, 'Amina Wanjiru', LoanStatus::Requested, 120000, 6);
    $viewer = loanListViewer($this->group, GroupRole::Member);

    $this->actingAs($viewer)->get(route('loans.index'))
        ->assertOk()
        ->assertSee('Amina Wanjiru')
        ->assertSee('1,200.00')
        ->assertSee('6 months');
});

it('labels each loan status', function (LoanStatus $status, string $label) {
    loanListLoan($this->group, 'Status Borrower', $status);
    $viewer = loanListViewer($this->group, GroupRole::Member);

    $this->actingAs($viewer)->get(route('loans.index'))->assertOk()->assertSee($label);
})->with([
    'requested' => [LoanStatus::Requested, 'Requested'],
    'approved' => [LoanStatus::Approved, 'Approved'],
    'rejected' => [LoanStatus::Rejected, 'Rejected'],
    'disbursed' => [LoanStatus::Disbursed, 'Disbursed'],
    'closed' => [LoanStatus::Closed, 'Closed'],
]);

it('never lists loans of another group', function () {
    $other = Group::factory()->create();
    loanListLoan($other, 'Outsider Borrower');
    loanListLoan($this->group, 'Insider Borrower');
    $viewer = loanListViewer($this->group, GroupRole::Member);

    $this->actingAs($viewer)->get(route('loans.index'))
        ->assertOk()
        ->assertSee('Insider Borrower')
        ->assertDontSee('Outsider Borrower');
});

it('withholds phone numbers and approver names', function () {
    $loan = loanListLoan($this->group, 'Private Borrower', phone: '+254799000111');
    loanListApproval($this->group, $loan, 'Secret Voter');
    $viewer = loanListViewer($this->group, GroupRole::Member);

    $this->actingAs($viewer)->get(route('loans.index'))
        ->assertOk()
        ->assertSee('Private Borrower')
        ->assertDontSee('+254799000111')
        ->assertDontSee('Secret Voter');
});

it('shows approval progress as a count', function () {
    $voted = loanListLoan($this->group, 'Voted Borrower');
    loanListApproval($this->group, $voted, 'Counted Voter');
    loanListLoan($this->group, 'Unvoted Borrower');
    $viewer = loanListViewer($this->group, GroupRole::Member);

    $this->actingAs($viewer)->get(route('loans.index'))
        ->assertOk()
        ->assertSee('1 of 2 approvals')
        ->assertSee('0 of 2 approvals');
});

it('lists the newest loan first', function () {
    loanListLoan($this->group, 'Alma Older');
    loanListLoan($this->group, 'Zed Newer');
    $viewer = loanListViewer($this->group, GroupRole::Member);

    $this->actingAs($viewer)->get(route('loans.index'))
        ->assertOk()
        ->assertSeeInOrder(['Zed Newer', 'Alma Older']);
});

it('shows an empty state when the group has no loans', function () {
    $viewer = loanListViewer($this->group, GroupRole::Member);

    $this->actingAs($viewer)->get(route('loans.index'))
        ->assertOk()
        ->assertSee('No loans have been requested yet.');
});

it('offers the request link to every role that may request', function (GroupRole $role) {
    $viewer = loanListViewer($this->group, $role);

    $this->actingAs($viewer)->get(route('loans.index'))
        ->assertOk()
        ->assertSee('href="'.route('loans.create').'"', false);
})->with([
    'admin' => [GroupRole::Admin],
    'treasurer' => [GroupRole::Treasurer],
    'secretary' => [GroupRole::Secretary],
    'member' => [GroupRole::Member],
]);

it('shows vote controls only to roles holding loans.approve', function (GroupRole $role, bool $sees) {
    $loan = loanListLoan($this->group, 'Vote Borrower', LoanStatus::Requested);
    $viewer = loanListViewer($this->group, $role);

    $response = $this->actingAs($viewer)->get(route('loans.index'))->assertOk();

    if ($sees) {
        $response->assertSee(route('loans.decide', $loan))
            ->assertSee('value="'.ApprovalDecision::Approved->value.'"', false)
            ->assertSee('value="'.ApprovalDecision::Rejected->value.'"', false);
    } else {
        $response->assertDontSee(route('loans.decide', $loan));
    }
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, true],
    'secretary' => [GroupRole::Secretary, true],
    'member' => [GroupRole::Member, false],
]);

it('shows the disburse control only to roles holding loans.disburse', function (GroupRole $role, bool $sees) {
    $loan = loanListLoan($this->group, 'Cash Borrower', LoanStatus::Approved);
    $viewer = loanListViewer($this->group, $role);

    $response = $this->actingAs($viewer)->get(route('loans.index'))->assertOk();

    if ($sees) {
        $response->assertSee(route('loans.disburse', $loan));
    } else {
        $response->assertDontSee(route('loans.disburse', $loan));
    }
})->with([
    'admin' => [GroupRole::Admin, false],
    'treasurer' => [GroupRole::Treasurer, true],
    'secretary' => [GroupRole::Secretary, false],
    'member' => [GroupRole::Member, false],
]);

it('hides vote controls unless the loan is requested', function (LoanStatus $status) {
    $loan = loanListLoan($this->group, 'Settled Borrower', $status);
    $viewer = loanListViewer($this->group, GroupRole::Admin);

    $this->actingAs($viewer)->get(route('loans.index'))
        ->assertOk()
        ->assertDontSee(route('loans.decide', $loan));
})->with([
    'approved' => [LoanStatus::Approved],
    'rejected' => [LoanStatus::Rejected],
    'disbursed' => [LoanStatus::Disbursed],
    'closed' => [LoanStatus::Closed],
]);

it('hides the disburse control unless the loan is approved', function (LoanStatus $status) {
    $loan = loanListLoan($this->group, 'Pending Borrower', $status);
    $viewer = loanListViewer($this->group, GroupRole::Treasurer);

    $this->actingAs($viewer)->get(route('loans.index'))
        ->assertOk()
        ->assertDontSee(route('loans.disburse', $loan));
})->with([
    'requested' => [LoanStatus::Requested],
    'rejected' => [LoanStatus::Rejected],
    'disbursed' => [LoanStatus::Disbursed],
    'closed' => [LoanStatus::Closed],
]);

it('displays a decision error after a rejected vote', function () {
    $loan = loanListLoan($this->group, 'Error Borrower', LoanStatus::Requested);
    $viewer = loanListViewer($this->group, GroupRole::Treasurer);

    $this->actingAs($viewer)->from(route('loans.index'))->followingRedirects()
        ->post(route('loans.decide', $loan), ['decision' => 'maybe'])
        ->assertOk()
        ->assertSee('selected decision is invalid');
});

it('displays a disbursement error after a rejected disbursement', function () {
    $loan = loanListLoan($this->group, 'Error Borrower', LoanStatus::Approved);
    $viewer = loanListViewer($this->group, GroupRole::Treasurer);

    $this->actingAs($viewer)->from(route('loans.index'))->followingRedirects()
        ->post(route('loans.disburse', $loan))
        ->assertOk()
        ->assertSee('exceeds');
});
