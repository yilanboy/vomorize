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

        $candidates = $user->learningProgress()
            ->with('group.level.translation')
            ->where('group_id', '!=', $excludeGroup->id)
            ->where('stage', '>=', 1)
            ->where('stage', '<', LearningProgress::STAGE_MASTERED)
            ->get();

        $stage6RetryHours = LearningProgress::STAGE_FAILURE_COOLDOWN_HOURS[LearningProgress::STAGE_MASTERED];
        $ready = [];

        foreach ($candidates as $progress) {
            $isCooldownElapsed = $progress->next_review_at === null || $progress->next_review_at->lte($now);

            if (! $isCooldownElapsed) {
                continue;
            }

            $isStage6RetryWindow = $progress->next_review_at === null
                || $progress->last_reviewed_at->diffInHours($progress->next_review_at, false) <= $stage6RetryHours;

            $isStage6Failed = $progress->stage === (LearningProgress::STAGE_MASTERED - 1)
                && $progress->last_score < 90
                && $isStage6RetryWindow;

            $isFailed = $progress->last_score < 80 || $isStage6Failed;

            $ready[] = [
                'progress' => $progress,
                'is_failed' => $isFailed,
                'next_review_timestamp' => $progress->next_review_at !== null
                    ? $progress->next_review_at->timestamp
                    : 0,
            ];
        }

        if ($ready === []) {
            return null;
        }

        usort($ready, static function (array $a, array $b): int {
            if ($a['is_failed'] !== $b['is_failed']) {
                return $a['is_failed'] ? -1 : 1;
            }

            if ($a['next_review_timestamp'] !== $b['next_review_timestamp']) {
                return $a['next_review_timestamp'] <=> $b['next_review_timestamp'];
            }

            return $a['progress']->group_id <=> $b['progress']->group_id;
        });

        /** @var LearningProgress $first */
        $first = $ready[0]['progress'];
        $levelId = $first->level_id;
        $levelName = $first->group !== null
            ? $first->group->level->name
            : (string) __('ui/learning.levels.level_badge', ['id' => $levelId]);
        $sequence = $first->group !== null ? $first->group->sequence : $first->group_id;

        return [
            'group_id' => $first->group_id,
            'group_title' => (string) __('ui/learning.group.title', [
                'level_name' => $levelName,
                'level_id' => $levelId,
                'sequence' => $sequence,
            ]),
            'target_stage' => min(LearningProgress::STAGE_MASTERED, $first->stage + 1),
            'review_url' => route('groups.quiz', ['group' => $first->group_id], false),
            'remaining_count' => count($ready),
        ];
    }
}
