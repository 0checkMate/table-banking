<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Groups\CreateGroup;
use App\Http\Requests\StoreGroupRequest;
use Illuminate\Http\RedirectResponse;

final class StoreGroupController extends Controller
{
    public function __invoke(StoreGroupRequest $request, CreateGroup $createGroup): RedirectResponse
    {
        $group = $createGroup->handle($request->user(), $request->validated('name'));

        // SetCurrentGroup would otherwise keep a user with two groups in the older one.
        $request->session()->put('current_group_id', $group->id);

        return redirect()->route('dashboard')->with('banner', 'Group created.');
    }
}
