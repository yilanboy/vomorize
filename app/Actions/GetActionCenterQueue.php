<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\LearningProgress;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * @phpstan-import-type RecommendedNextGroup from GetRecommendedNextGroup
 *
 * @phpstan-type DueReviewItem array{
 *     group_id: int,
 *     level_id: int,
 *     group_title: string,
 *     stage: int,
 *     target_stage: int,
 *     badge_text: string,
 *     badge_variant: string,
 *     last_score: int|null,
 *     is_failed: bool,
 *     review_url: string,
 * }
 */
readonly class GetActionCenterQueue
{
    public function __construct(
        private GetRecommendedNextGroup $getRecommendedNextGroup,
    ) {}

    /**
     * @param  Collection<int, LearningProgress>  $userProgress
     * @return array{
     *     due_reviews: array<int, DueReviewItem>,
     *     recommended_next_group: RecommendedNextGroup|null,
     * }
     */
    public function handle(Collection $userProgress, CarbonInterface $now): array
    {
        return [
            'due_reviews' => $this->buildDueReviews($userProgress, $now),
            'recommended_next_group' => $this->getRecommendedNextGroup->handle($userProgress),
        ];
    }

    /**
     * @param  Collection<int, LearningProgress>  $userProgress
     * @return array<int, DueReviewItem>
     */
    private function buildDueReviews(Collection $userProgress, CarbonInterface $now): array
    {
        $dueReviews = [];

        foreach ($userProgress as $progress) {
            if (! $this->isDueForReview($progress, $now)) {
                continue;
            }

            $stage = $progress->stage;
            $targetStage = min(LearningProgress::STAGE_MASTERED, $stage + 1);
            $badge = $this->resolveDueReviewBadge($progress, $targetStage);

            $dueReviews[] = [
                'group_id' => $progress->group_id,
                'level_id' => $progress->level_id,
                'group_title' => $progress->displayGroupTitle(),
                'stage' => $stage,
                'target_stage' => $targetStage,
                'badge_text' => $badge['text'],
                'badge_variant' => $badge['variant'],
                'last_score' => $progress->last_score,
                'is_failed' => $progress->isLastAttemptFailed(),
                'review_url' => $stage === LearningProgress::STAGE_UNSTARTED
                    ? route('groups.intro', ['group' => $progress->group_id], false)
                    : route('groups.quiz', ['group' => $progress->group_id], false),
                'next_review_at' => $progress->next_review_at,
            ];
        }

        usort($dueReviews, static fn (array $a, array $b): int => [
            ! $a['is_failed'],
            $a['next_review_at']->timestamp ?? 0,
            $a['group_id'],
        ] <=> [
            ! $b['is_failed'],
            $b['next_review_at']->timestamp ?? 0,
            $b['group_id'],
        ]);

        return array_map(static function (array $item): array {
            unset($item['next_review_at']);

            return $item;
        }, $dueReviews);
    }

    private function isDueForReview(LearningProgress $progress, CarbonInterface $now): bool
    {
        if ($progress->stage >= LearningProgress::STAGE_MASTERED) {
            return false;
        }

        return $progress->next_review_at === null || $progress->next_review_at->lte($now);
    }

    /**
     * @return array{text: string, variant: string}
     */
    private function resolveDueReviewBadge(LearningProgress $progress, int $targetStage): array
    {
        if ($progress->isLastAttemptFailed()) {
            return [
                'text' => (string) __('ui/dashboard.action_center.badge_retake', ['stage' => $targetStage]),
                'variant' => 'warning',
            ];
        }

        if ($targetStage >= LearningProgress::STAGE_MASTERED) {
            return [
                'text' => (string) __('ui/dashboard.action_center.badge_final', [
                    'stage' => LearningProgress::STAGE_MASTERED,
                ]),
                'variant' => 'success',
            ];
        }

        return [
            'text' => (string) __('ui/dashboard.action_center.badge_challenge', ['stage' => $targetStage]),
            'variant' => 'primary',
        ];
    }
}
