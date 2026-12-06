<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Groups\ProvisionGroupRoles;
use App\Models\Group;
use Illuminate\Console\Command;

final class ProvisionAllGroupRoles extends Command
{
    protected $signature = 'groups:provision-roles';

    protected $description = 'Re-provision roles and permissions for every existing group (idempotent).';

    public function handle(ProvisionGroupRoles $provision): int
    {
        $count = 0;

        Group::query()->orderBy('id')->each(function (Group $group) use ($provision, &$count): void {
            $provision->handle($group);
            $count++;
        });

        $this->info("Provisioned roles for {$count} group(s).");

        return self::SUCCESS;
    }
}
