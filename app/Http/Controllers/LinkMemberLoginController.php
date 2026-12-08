<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Members\LinkMemberLogin;
use App\Exceptions\MemberRejected;
use App\Http\Requests\LinkMemberLoginRequest;
use App\Models\Member;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

final class LinkMemberLoginController extends Controller
{
    public function __invoke(
        LinkMemberLoginRequest $request,
        Member $member,
        LinkMemberLogin $linkMemberLogin,
    ): RedirectResponse {
        try {
            $linkMemberLogin->handle($member, $request->validated('email'));
        } catch (MemberRejected $e) {
            throw ValidationException::withMessages(['member' => $e->getMessage()]);
        }

        return redirect()->route('members.index')->with('banner', 'Login linked.');
    }
}
