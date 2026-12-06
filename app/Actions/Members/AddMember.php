<?php

declare(strict_types=1);

namespace App\Actions\Members;

use App\Enums\MemberStatus;
use App\Exceptions\MemberRejected;
use App\Models\Member;
use App\Support\CurrentGroup;
use App\Support\PhoneNumberNormaliser;
use Illuminate\Support\Facades\DB;
use LogicException;

final class AddMember
{
    public function __construct(
        private readonly CurrentGroup $currentGroup,
        private readonly PhoneNumberNormaliser $phoneNumbers,
    ) {}

    public function handle(string $name, string $phone): Member
    {
        if ($this->currentGroup->id() === null) {
            throw new LogicException('A current group is required to add a member.');
        }

        $name = trim($name);

        if ($name === '') {
            throw new MemberRejected('A member name is required.');
        }

        $normalised = $this->phoneNumbers->normalise($phone);

        if ($normalised === null) {
            throw new MemberRejected('A valid phone number is required.');
        }

        return DB::transaction(function () use ($name, $normalised): Member {
            // GroupScope limits this check to the current group; exited members count too.
            if (Member::query()->where('phone', $normalised)->exists()) {
                throw new MemberRejected('That phone number already belongs to a member of this group.');
            }

            return Member::create([
                'name' => $name,
                'phone' => $normalised,
                'status' => MemberStatus::Active,
                'joined_on' => now(),
            ]);
        });
    }
}
