<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SwitchGroupRequest;
use Illuminate\Http\RedirectResponse;

final class SwitchGroupController extends Controller
{
    public function __invoke(SwitchGroupRequest $request): RedirectResponse
    {
        $request->session()->put('current_group_id', $request->integer('group_id'));

        return redirect()->route('dashboard');
    }
}
