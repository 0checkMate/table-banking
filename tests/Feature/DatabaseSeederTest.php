<?php

declare(strict_types=1);

use App\Models\Group;
use Database\Seeders\DatabaseSeeder;
use Spatie\Permission\Models\Role;

it('provisions the four roles for the demo group when seeded through DatabaseSeeder', function () {
    $this->seed(DatabaseSeeder::class);

    $group = Group::query()->where('name', 'Demo Chama')->firstOrFail();

    expect(Role::query()->where('group_id', $group->id)->count())->toBe(4);
});
