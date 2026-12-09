<?php

declare(strict_types=1);

use App\Enums\GroupPermission;
use App\Enums\GroupRole;

it('names the cash position permission', function () {
    expect(GroupPermission::ViewCashPosition->value)->toBe('ledger.view_cash_position');
});

it('grants the cash position permission only to the expected roles', function (GroupRole $role, bool $expected) {
    expect(in_array(GroupPermission::ViewCashPosition, $role->permissions(), true))->toBe($expected);
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, true],
    'secretary' => [GroupRole::Secretary, false],
    'member' => [GroupRole::Member, false],
]);
