<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Members\ChangeMemberStatus;
use App\Enums\MemberStatus;
use App\Exceptions\MemberRejected;
use App\Http\Requests\ChangeMemberStatusRequest;
use App\Models\Member;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

final class ChangeMemberStatusController extends Controller
{
    public function __invoke(
        ChangeMemberStatusRequest $request,
        Member $member,
        ChangeMemberStatus $changeMemberStatus,
    ): RedirectResponse {
        $status = MemberStatus::from($request->validated('status'));

        try {
            $changeMemberStatus->handle($member, $status);
        } catch (MemberRejected $e) {
            throw ValidationException::withMessages(['member' => $e->getMessage()]);
        }

        $banner = match ($status) {
            MemberStatus::Exited => 'Member exited.',
            MemberStatus::Active => 'Member reactivated.',
        };

        return redirect()->route('members.index')->with('banner', $banner);
    }
}
