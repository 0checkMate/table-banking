<?php

use App\Models\Group;

it('defaults the approvals required to two', function () {
    $group = Group::factory()->create();

    expect($group->fresh()->approvals_required)->toBe(2);
});

it('stores an explicit approvals required value', function () {
    $group = Group::factory()->create(['approvals_required' => 3]);

    expect($group->fresh()->approvals_required)->toBe(3);
});
