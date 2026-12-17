<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\LearningProgress;
use Carbon\CarbonInterface;

readonly class InferLastPassed
{
    /**
     * Infer whether the latest synced attempt passed based on stage, score, and cooldown window.
     */
    public function handle(
        int $stage,
        int $lastScore,
        CarbonInterface $lastReviewedAt,
        ?CarbonInterface $nextReviewAt,
    ): bool {
        if ($lastScore < LearningProgress::PASS_THRESHOLD_DEFAULT) {
            return false;
        }

        $masteredRetryHours = LearningProgress::STAGE_FAILURE_COOLDOWN_HOURS[LearningProgress::STAGE_MASTERED];
        $isMasteredRetryWindow =
            $nextReviewAt === null
            || $lastReviewedAt->diffInSeconds($nextReviewAt) <= (($masteredRetryHours * 3600) + 60);

        if (
            $stage === (LearningProgress::STAGE_MASTERED - 1)
            && $lastScore < LearningProgress::PASS_THRESHOLD_MASTERED
            && $isMasteredRetryWindow
        ) {
            return false;
        }

        return true;
    }
}
