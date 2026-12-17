<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\User;
use Carbon\CarbonInterface;

readonly class GetNextReadyReviewGroup
{
    /**
     * Find the highest-priority ready review group for the user, excluding the given group.
     *
     * @return array{
     *     group_id: int,
     *     group_title: string,
     *     target_stage: int,
     *     review_url: string,
     *     remaining_count: int,
     * }|null
     */
    public function handle(User $user, Group $excludeGroup, ?CarbonInterface $now = null): ?array
    {
        $now ??= now();

        $baseQuery = $user
            ->learningProgress()
            ->where('group_id', '!=', $excludeGroup->id)
            ->readyForReview($now);

        $remainingCount = (clone $baseQuery)->count();

        if ($remainingCount === 0) {
            return null;
        }

        /** @var LearningProgress|null $first */
        $first = $baseQuery
            ->with('group.level.translation')
            ->orderByReviewPriority()
            ->first();

        if (! $first instanceof LearningProgress) {
            return null;
        }

        $groupTitle = $first->group !== null
            ? $first->group->displayTitle()
            : (string) __('ui/learning.group.title', [
                'level_name' => (string) __('ui/learning.levels.level_badge', ['id' => $first->level_id]),
                'level_id' => $first->level_id,
                'sequence' => $first->group_id,
            ]);

        return [
            'group_id' => $first->group_id,
            'group_title' => $groupTitle,
            'target_stage' => min(LearningProgress::STAGE_MASTERED, $first->stage + 1),
            'review_url' => route('groups.quiz', ['group' => $first->group_id], false),
            'remaining_count' => $remainingCount,
        ];
    }
}
