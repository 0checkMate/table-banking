<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\MemberStatus;
use App\Models\LedgerEntry;
use App\Models\Member;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class CreateContributionController extends Controller
{
    public function __invoke(): View
    {
        Gate::authorize('recordContribution', LedgerEntry::class);

        return view('contributions.create', [
            'members' => Member::query()
                ->where('status', MemberStatus::Active->value)
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }
}
