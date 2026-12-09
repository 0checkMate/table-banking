<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Member;
use App\Services\Members\MemberStatement;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

final class ShowMemberStatementController extends Controller
{
    public function __invoke(Member $member, MemberStatement $memberStatement): View
    {
        Gate::authorize('viewStatement', $member);

        return view('members.statement', [
            'statement' => $memberStatement->for($member),
        ]);
    }
}
