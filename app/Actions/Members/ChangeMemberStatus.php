<?php

declare(strict_types=1);

namespace App\Actions\Members;

use App\Enums\GroupPermission;
use App\Enums\LoanStatus;
use App\Enums\MemberStatus;
use App\Exceptions\MemberRejected;
use App\Models\Group;
use App\Models\Loan;
use App\Models\Member;
use App\Models\User;
use App\Services\Members\ActiveAdminCount;
use App\Support\CurrentGroup;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Permission\PermissionRegistrar;

final class ChangeMemberStatus
{
    public function __construct(
        private readonly CurrentGroup $currentGroup,
        private readonly ActiveAdminCount $adminCount,
    ) {}

    public function handle(Member $member, MemberStatus $status): Member
    {
        $groupId = $this->currentGroup->id();

        if ($groupId === null) {
            throw new LogicException('A current group is required to change a member status.');
        }

        if ($member->group_id !== $groupId) {
            throw new MemberRejected('That member does not belong to the current group.');
        }

        return DB::transaction(function () use ($member, $status, $groupId): Member {
            // Lock order: group first, then member (decision 57).
            Group::query()->whereKey($groupId)->lockForUpdate()->firstOrFail();
            $locked = Member::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === $status) {
                throw new MemberRejected("That member is already {$status->value}.");
            }

            if ($status === MemberStatus::Exited) {
                $this->assertCanExit($locked, $groupId);
            }

            $locked->update(['status' => $status]);

            return $locked;
        });
    }

    private function assertCanExit(Member $member, int $groupId): void
    {
        $hasOpenLoan = Loan::query()
            ->where('member_id', $member->id)
            ->whereIn('status', [LoanStatus::Requested, LoanStatus::Approved, LoanStatus::Disbursed])
            ->exists();

        if ($hasOpenLoan) {
            throw new MemberRejected('An exit is refused while the member has an open loan.');
        }

        if ($member->user_id === null || ! $this->holdsAssignPermission($member->user_id, $groupId)) {
            return;
        }

        if ($this->adminCount->excluding($member) === 0) {
            throw new MemberRejected('The last active admin cannot exit the group.');
        }
    }

    private function holdsAssignPermission(int $userId, int $groupId): bool
    {
        $registrar = app(PermissionRegistrar::class);
        $previousTeamId = $registrar->getPermissionsTeamId();

        try {
            $registrar->setPermissionsTeamId($groupId);

            $user = User::query()->find($userId);

            return $user !== null
                && $user->checkPermissionTo(GroupPermission::AssignRoles->value);
        } finally {
            $registrar->setPermissionsTeamId($previousTeamId);
        }
    }
}
