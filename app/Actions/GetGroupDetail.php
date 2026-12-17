<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Group;

readonly class GetGroupDetail
{
    /**
     * Load the group's level relation for detail display.
     */
    public function handle(Group $group): Group
    {
        $group->loadMissing('level.translation');

        return $group;
    }
}
