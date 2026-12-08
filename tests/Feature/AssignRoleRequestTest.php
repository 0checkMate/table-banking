<?php

declare(strict_types=1);

use App\Enums\GroupRole;
use App\Http\Requests\AssignRoleRequest;
use Illuminate\Support\Facades\Validator;

/**
 * @param  array<string, mixed>  $input
 * @return list<string>
 */
function memberRoleRequestErrorKeys(array $input): array
{
    return Validator::make($input, (new AssignRoleRequest)->rules())->errors()->keys();
}

it('accepts each defined role', function (GroupRole $role) {
    expect(memberRoleRequestErrorKeys(['role' => $role->value]))->toBe([]);
})->with([
    'admin' => [GroupRole::Admin],
    'treasurer' => [GroupRole::Treasurer],
    'secretary' => [GroupRole::Secretary],
    'member' => [GroupRole::Member],
]);

it('rejects an invalid role field', function (array $input) {
    expect(memberRoleRequestErrorKeys($input))->toBe(['role']);
})->with([
    'missing' => [[]],
    'blank' => [['role' => '']],
    'unknown value' => [['role' => 'owner']],
    'wrong case' => [['role' => 'Admin']],
    'array' => [['role' => ['admin']]],
]);
