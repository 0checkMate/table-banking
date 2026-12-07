<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Members\UpdateMember;
use App\Exceptions\MemberRejected;
use App\Http\Requests\UpdateMemberRequest;
use App\Models\Member;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

final class UpdateMemberController extends Controller
{
    public function __invoke(UpdateMemberRequest $request, Member $member, UpdateMember $updateMember): RedirectResponse
    {
        try {
            $updateMember->handle(
                $member,
                $request->validated('name'),
                $request->validated('phone'),
            );
        } catch (MemberRejected $e) {
            throw ValidationException::withMessages(['member' => $e->getMessage()]);
        }

        return redirect()->route('members.index')->with('banner', 'Member updated.');
    }
}
