<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Group;

readonly class GetAdjacentGroupIds
{
    /**
     * Find the previous and next group IDs within the same level.
     *
     * @return array{
     *     prev_group_id: int|null,
     *     next_group_id: int|null,
     * }
     */
    public function handle(Group $group): array
    {
        /** @var int|null $prevGroupId */
        $prevGroupId = Group::query()
            ->where('level_id', $group->level_id)
            ->where('sequence', '<', $group->sequence)
            ->orderByDesc('sequence')
            ->value('id');

        /** @var int|null $nextGroupId */
        $nextGroupId = Group::query()
            ->where('level_id', $group->level_id)
            ->where('sequence', '>', $group->sequence)
            ->orderBy('sequence')
            ->value('id');

        return [
            'prev_group_id' => $prevGroupId,
            'next_group_id' => $nextGroupId,
        ];
    }
}
