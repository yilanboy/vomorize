<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\User;

readonly class ResolveAvailableQuizGroupIds
{
    /**
     * Resolve available passed group IDs for a member or guest.
     *
     * @param  array<int, int>  $passedGroupIds
     * @return array<int, int>
     */
    public function handle(?User $user, array $passedGroupIds = []): array
    {
        if ($user instanceof User) {
            /** @var array<int, int> */
            return LearningProgress::query()
                ->where('user_id', $user->id)
                ->where('stage', '>', LearningProgress::STAGE_UNSTARTED)
                ->pluck('group_id')
                ->map(static fn ($id): int => (int) $id)
                ->values()
                ->all();
        }

        if ($passedGroupIds === []) {
            return [];
        }

        /** @var array<int, int> */
        return Group::query()
            ->whereIn('id', $passedGroupIds)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();
    }
}
