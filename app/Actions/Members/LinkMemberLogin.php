<?php

declare(strict_types=1);

namespace App\Actions\Members;

use App\Enums\MemberStatus;
use App\Exceptions\MemberRejected;
use App\Models\Group;
use App\Models\Member;
use App\Models\User;
use App\Support\CurrentGroup;
use Illuminate\Support\Facades\DB;
use LogicException;

final class LinkMemberLogin
{
    private const GENERIC_REFUSAL = 'No account could be linked with that email address.';

    public function __construct(
        private readonly CurrentGroup $currentGroup,
    ) {}

    public function handle(Member $member, string $email): Member
    {
        $groupId = $this->currentGroup->id();

        if ($groupId === null) {
            throw new LogicException('A current group is required to link a member to a login.');
        }

        if ($member->group_id !== $groupId) {
            throw new MemberRejected('That member does not belong to the current group.');
        }

        return DB::transaction(function () use ($member, $email, $groupId): Member {
            // Lock order is always group first, then member (decision 57).
            Group::query()->whereKey($groupId)->lockForUpdate()->firstOrFail();
            $locked = Member::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== MemberStatus::Active) {
                throw new MemberRejected('An exited member cannot be linked to a login.');
            }

            if ($locked->user_id !== null) {
                throw new MemberRejected('That member already has a login linked.');
            }

            $email = mb_strtolower(trim($email));

            if ($email === '') {
                throw new MemberRejected(self::GENERIC_REFUSAL);
            }

            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

            if ($user === null) {
                throw new MemberRejected(self::GENERIC_REFUSAL);
            }

            // GroupScope limits this to the current group; exited members count too,
            // matching the unique index members_group_id_user_id_unique.
            if (Member::query()->where('user_id', $user->id)->exists()) {
                throw new MemberRejected(self::GENERIC_REFUSAL);
            }

            $locked->update(['user_id' => $user->id]);

            return $locked;
        });
    }
}
