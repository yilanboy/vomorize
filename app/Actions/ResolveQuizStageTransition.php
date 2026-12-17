<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\LearningProgress;
use Carbon\CarbonInterface;

readonly class ResolveQuizStageTransition
{
    /**
     * Determine pass/fail outcome, next stage, and next review timestamp for a quiz attempt.
     *
     * @return array{
     *     stage: int,
     *     is_passed: bool,
     *     next_review_at: CarbonInterface|null,
     * }
     */
    public function handle(int $currentStage, int $score, CarbonInterface $now): array
    {
        $targetStage = min(LearningProgress::STAGE_MASTERED, $currentStage + 1);
        $passThreshold = $targetStage >= LearningProgress::STAGE_MASTERED
            ? LearningProgress::PASS_THRESHOLD_MASTERED
            : LearningProgress::PASS_THRESHOLD_DEFAULT;
        $isPassed = $score >= $passThreshold;
        $cooldownHours = $isPassed
            ? (LearningProgress::STAGE_COOLDOWN_HOURS[$targetStage] ?? null)
            : (LearningProgress::STAGE_FAILURE_COOLDOWN_HOURS[$targetStage] ?? null);

        return [
            'stage' => $isPassed ? $targetStage : $currentStage,
            'is_passed' => $isPassed,
            'next_review_at' => $cooldownHours !== null ? $now->copy()->addHours($cooldownHours) : null,
        ];
    }
}
