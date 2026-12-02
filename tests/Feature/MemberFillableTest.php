<?php

declare(strict_types=1);

use App\Models\Member;

it('does not allow group_id to be mass assigned on members', function () {
    expect((new Member)->getFillable())->not->toContain('group_id');
});
