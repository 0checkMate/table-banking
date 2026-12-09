<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Member;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class ListMembersController extends Controller
{
    public function __invoke(): View
    {
        Gate::authorize('manageMembers', Member::class);

        $showAccess = Gate::allows('assignRoles', Member::class);
        $query = Member::query()->orderBy('name');

        $members = $showAccess
            ? $query->with(['user:id', 'user.roles'])->get(['id', 'group_id', 'name', 'phone', 'status', 'user_id'])
            : $query->get(['id', 'group_id', 'name', 'phone', 'status', 'user_id']);

        return view('members.index', [
            'members' => $members,
            'showAccess' => $showAccess,
        ]);
    }
}
