<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Loan;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class CreateLoanController extends Controller
{
    public function __invoke(): View
    {
        Gate::authorize('requestLoan', Loan::class);

        return view('loans.create');
    }
}
