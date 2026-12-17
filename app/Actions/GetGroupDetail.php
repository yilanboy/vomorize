<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Group;

readonly class GetGroupDetail
{
    /**
     * Load the group's level relation, optional vocabulary count, and optional adjacent group IDs.
     *
     * @return array{
     *     group: Group,
     *     prev_group_id: int|null,
     *     next_group_id: int|null,
     * }
     */
    public function handle(Group $group, bool $includeAdjacent = false, bool $includeVocabularyCount = false): array
    {
        $group->loadMissing('level.translation');

        if ($includeVocabularyCount) {
            $group->loadCount('vocabularies');
        }

        $prevGroupId = null;
        $nextGroupId = null;

        if ($includeAdjacent) {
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
        }

        return [
            'group' => $group,
            'prev_group_id' => $prevGroupId,
            'next_group_id' => $nextGroupId,
        ];
    }
}
