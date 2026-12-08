<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class EditMemberController extends Controller
{
    public function __invoke(Member $member): View
    {
        Gate::authorize('manageMembers', Member::class);

        $canAssign = Gate::allows('assignRoles', Member::class);
        $currentRole = null;

        if ($canAssign && $member->user_id !== null) {
            $currentRole = User::query()->find($member->user_id)?->getRoleNames()->first();
        }

        return view('members.edit', [
            'member' => $member,
            'canAssign' => $canAssign,
            'currentRole' => $currentRole,
        ]);
    }
}
