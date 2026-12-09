<?php

declare(strict_types=1);

use App\Enums\GroupPermission;
use App\Enums\GroupRole;

it('names the view statements permission', function () {
    expect(GroupPermission::ViewStatements->value)->toBe('members.view_statements');
});

it('grants the view statements permission only to the expected roles', function (GroupRole $role, bool $expected) {
    expect(in_array(GroupPermission::ViewStatements, $role->permissions(), true))->toBe($expected);
})->with([
    'admin' => [GroupRole::Admin, true],
    'treasurer' => [GroupRole::Treasurer, true],
    'secretary' => [GroupRole::Secretary, false],
    'member' => [GroupRole::Member, false],
]);
