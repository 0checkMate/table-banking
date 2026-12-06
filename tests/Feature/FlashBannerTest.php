<?php

declare(strict_types=1);

use App\Enums\ApprovalDecision;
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

/**
 * A group with a treasurer, a borrower named "Banner Borrower", one requested
 * loan and one disbursed loan (single installment: principal 100000, interest 10000).
 *
 * @return array{0: User, 1: Loan, 2: Loan}
 */
function flashBannerContext(): array
{
    $group = Group::factory()->create();

    $borrowerUser = User::factory()->create();
    $borrower = Member::factory()->for($group)->create([
        'user_id' => $borrowerUser->id,
        'name' => 'Banner Borrower',
    ]);

    $treasurer = User::factory()->create();
    Member::factory()->for($group)->create(['user_id' => $treasurer->id]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $borrowerUser->assignRole(GroupRole::Member->value);
    $treasurer->assignRole(GroupRole::Treasurer->value);

    $requested = Loan::factory()->create([
        'member_id' => $borrower->id,
        'principal' => 100000,
        'term_months' => 1,
    ]);

    $disbursed = Loan::factory()->create([
        'member_id' => $borrower->id,
        'principal' => 100000,
        'term_months' => 1,
        'status' => LoanStatus::Disbursed->value,
        'disbursed_on' => now(),
    ]);
    LoanInstallment::factory()->create([
        'loan_id' => $disbursed->id,
        'sequence' => 1,
        'principal_due' => 100000,
        'interest_due' => 10000,
    ]);

    return [$treasurer, $requested, $disbursed];
}

it('shows the banner on the loan list after a decision', function () {
    [$treasurer, $requested] = flashBannerContext();

    $this->actingAs($treasurer)
        ->from(route('loans.index'))
        ->followingRedirects()
        ->post("/loans/{$requested->id}/decision", ['decision' => ApprovalDecision::Rejected->value])
        ->assertOk()
        ->assertSee('Banner Borrower')
        ->assertSee('Loan request rejected.');
});

it('shows the banner on the loan detail page after a repayment', function () {
    [$treasurer, , $disbursed] = flashBannerContext();

    $this->actingAs($treasurer)
        ->from(route('loans.index'))
        ->followingRedirects()
        ->post("/loans/{$disbursed->id}/repayments", [
            'amount' => '500.00',
            'occurred_on' => now()->format('Y-m-d'),
            'reference' => 'BANNERREF1',
        ])
        ->assertOk()
        ->assertSee('Total still owed')
        ->assertSee('Repayment recorded.');
});

it('renders a banner flash message in the layout', function () {
    $this->actingAs(User::factory()->create())
        ->withSession(['banner' => 'Banner message for the layout.'])
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('Banner message for the layout.');
});

it('does not render the status session key as a banner', function () {
    $this->actingAs(User::factory()->create())
        ->withSession(['status' => 'raw-status-code'])
        ->get('/dashboard')
        ->assertOk()
        ->assertDontSee('raw-status-code');
});
