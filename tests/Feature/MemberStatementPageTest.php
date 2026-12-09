<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\LedgerEntry;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Spatie\Permission\PermissionRegistrar;

function memberStatementHttpPerson(Group $group, GroupRole $role): array
{
    $user = User::factory()->create();
    $member = Member::factory()->for($group)->create(['user_id' => $user->id]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($group->id);
    $user->assignRole($role->value);
    $user->unsetRelation('roles')->unsetRelation('permissions');

    return [$user, $member];
}

beforeEach(function () {
    app(CurrentGroup::class)->forget();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->group = Group::factory()->create();
    $this->target = Member::factory()->for($this->group)->create(['name' => 'Target Person']);
});

it('lets an officer view the statement of any member', function (GroupRole $role) {
    [$viewer] = memberStatementHttpPerson($this->group, $role);

    $this->actingAs($viewer)
        ->get(route('members.statement', $this->target))
        ->assertOk()
        ->assertViewIs('members.statement')
        ->assertViewHas('statement', fn (array $statement) => $statement['member_name'] === 'Target Person');
})->with([
    'admin' => [GroupRole::Admin],
    'treasurer' => [GroupRole::Treasurer],
]);

it('refuses a non-officer who views the statement of another member', function (GroupRole $role) {
    [$viewer] = memberStatementHttpPerson($this->group, $role);

    $this->actingAs($viewer)
        ->get(route('members.statement', $this->target))
        ->assertForbidden();
})->with([
    'secretary' => [GroupRole::Secretary],
    'member' => [GroupRole::Member],
]);

it('lets an owner without the permission view their own statement', function (GroupRole $role) {
    [$viewer, $own] = memberStatementHttpPerson($this->group, $role);

    $this->actingAs($viewer)
        ->get(route('members.statement', $own))
        ->assertOk()
        ->assertViewIs('members.statement')
        ->assertViewHas('statement', fn (array $statement) => $statement['member_name'] === $own->name);
})->with([
    'member' => [GroupRole::Member],
    'secretary' => [GroupRole::Secretary],
]);

it('delivers only the entries of the viewed member', function () {
    [$viewer, $own] = memberStatementHttpPerson($this->group, GroupRole::Member);

    app(CurrentGroup::class)->set($this->group);
    foreach ([[$own, 'MP-OWN'], [$this->target, 'MP-OTHER']] as [$member, $reference]) {
        LedgerEntry::create([
            'member_id' => $member->id,
            'type' => 'contribution',
            'direction' => 'in',
            'amount' => 4200,
            'reference' => $reference,
            'occurred_on' => '2026-12-02',
            'recorded_by' => $viewer->id,
        ]);
    }
    app(CurrentGroup::class)->forget();

    $this->actingAs($viewer)
        ->get(route('members.statement', $own))
        ->assertOk()
        ->assertViewHas('statement', fn (array $statement) => array_column($statement['entries'], 'reference') === ['MP-OWN']);
});

it('returns 404 for a member of another group', function () {
    [$viewer] = memberStatementHttpPerson($this->group, GroupRole::Admin);
    $outsider = Member::factory()->create();

    $this->actingAs($viewer)->get(route('members.statement', $this->target))->assertOk();
    $this->actingAs($viewer)->get(route('members.statement', $outsider))->assertNotFound();
});

it('redirects a guest to the login page', function () {
    $this->get(route('members.statement', $this->target))->assertRedirect(route('login'));
});

it('accepts only a numeric member id', function () {
    [$viewer] = memberStatementHttpPerson($this->group, GroupRole::Admin);

    $this->actingAs($viewer)->get(route('members.statement', $this->target))->assertOk();
    $this->actingAs($viewer)->get('/members/abc/statement')->assertNotFound();
});
