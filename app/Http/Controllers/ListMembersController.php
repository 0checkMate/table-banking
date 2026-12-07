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

        return view('members.index', [
            'members' => Member::query()
                ->orderBy('name')
                ->get(['id', 'name', 'phone', 'status']),
        ]);
    }
}
