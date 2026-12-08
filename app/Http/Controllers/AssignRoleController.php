<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Members\AssignRole;
use App\Enums\GroupRole;
use App\Exceptions\MemberRejected;
use App\Http\Requests\AssignRoleRequest;
use App\Models\Member;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

final class AssignRoleController extends Controller
{
    public function __invoke(
        AssignRoleRequest $request,
        Member $member,
        AssignRole $assignRole,
    ): RedirectResponse {
        try {
            $assignRole->handle($member, GroupRole::from($request->validated('role')));
        } catch (MemberRejected $e) {
            throw ValidationException::withMessages(['member' => $e->getMessage()]);
        }

        return redirect()->route('members.index')->with('banner', 'Role assigned.');
    }
}
