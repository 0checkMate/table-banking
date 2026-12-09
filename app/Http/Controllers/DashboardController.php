<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Dashboard\DashboardFigures;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardFigures $figures): View
    {
        return view('dashboard', [
            'figures' => $figures->for($request->user()),
        ]);
    }
}
