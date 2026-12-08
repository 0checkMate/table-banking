<?php

declare(strict_types=1);

use App\Http\Requests\LinkMemberLoginRequest;
use Illuminate\Support\Facades\Validator;

/**
 * @param  array<string, mixed>  $input
 * @return list<string>
 */
function memberLinkRequestErrorKeys(array $input): array
{
    return Validator::make($input, (new LinkMemberLoginRequest)->rules())->errors()->keys();
}

it('accepts a plain email address', function () {
    expect(memberLinkRequestErrorKeys(['email' => 'person@example.com']))->toBe([]);
});

it('rejects an invalid email field', function (array $input) {
    expect(memberLinkRequestErrorKeys($input))->toBe(['email']);
})->with([
    'missing' => [[]],
    'blank' => [['email' => '']],
    'whitespace only' => [['email' => '   ']],
    'array' => [['email' => ['person@example.com']]],
    'too long' => [['email' => str_repeat('a', 256)]],
]);
