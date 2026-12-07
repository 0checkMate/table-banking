<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Members\AddMember;
use App\Exceptions\MemberRejected;
use App\Http\Requests\StoreMemberRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

final class StoreMemberController extends Controller
{
    public function __invoke(StoreMemberRequest $request, AddMember $addMember): RedirectResponse
    {
        try {
            $addMember->handle(
                $request->validated('name'),
                $request->validated('phone'),
            );
        } catch (MemberRejected $e) {
            throw ValidationException::withMessages(['member' => $e->getMessage()]);
        }

        return redirect()->route('members.index')->with('banner', 'Member added.');
    }
}
