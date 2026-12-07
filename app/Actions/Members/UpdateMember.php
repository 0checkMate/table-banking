<?php

declare(strict_types=1);

namespace App\Actions\Members;

use App\Exceptions\MemberRejected;
use App\Models\Member;
use App\Support\CurrentGroup;
use App\Support\PhoneNumberNormaliser;
use Illuminate\Support\Facades\DB;
use LogicException;

final class UpdateMember
{
    public function __construct(
        private readonly CurrentGroup $currentGroup,
        private readonly PhoneNumberNormaliser $phoneNumbers,
    ) {}

    public function handle(Member $member, string $name, string $phone): Member
    {
        $groupId = $this->currentGroup->id();

        if ($groupId === null) {
            throw new LogicException('A current group is required to update a member.');
        }

        if ($member->group_id !== $groupId) {
            throw new MemberRejected('That member does not belong to the current group.');
        }

        $name = trim($name);

        if ($name === '') {
            throw new MemberRejected('A member name is required.');
        }

        $normalised = $this->phoneNumbers->normalise($phone);

        if ($normalised === null) {
            throw new MemberRejected('A valid phone number is required.');
        }

        return DB::transaction(function () use ($member, $name, $normalised): Member {
            // GroupScope limits this check to the current group; exited members count too.
            // The member's own row is excluded so an unchanged phone is not a duplicate.
            $taken = Member::query()
                ->where('phone', $normalised)
                ->whereKeyNot($member->id)
                ->exists();

            if ($taken) {
                throw new MemberRejected('That phone number already belongs to a member of this group.');
            }

            $member->update(['name' => $name, 'phone' => $normalised]);

            return $member;
        });
    }
}
