<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Member;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class EditMemberController extends Controller
{
    public function __invoke(Member $member): View
    {
        Gate::authorize('manageMembers', Member::class);

        return view('members.edit', ['member' => $member]);
    }
}
