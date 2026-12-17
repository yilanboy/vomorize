<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

readonly class SyncLearningProgress
{
    public function __construct(
        private RecordTodayCheckIn $recordTodayCheckIn,
        private NormalizeTimeZone $normalizeTimeZone,
    ) {}

    /**
     * @param  array<int, array{
     *     group_id: int,
     *     level_id?: int,
     *     stage: int,
     *     last_score: int,
     *     last_reviewed_at: string,
     *     next_review_at?: string|null,
     * }>  $localProgress
     */
    public function handle(
        User $user,
        array $localProgress,
        string $timezone = 'UTC',
        ?CarbonInterface $now = null,
    ): int {
        return DB::transaction(function () use ($user, $localProgress, $timezone, $now): int {
            $groupIds = array_column($localProgress, 'group_id');

            /** @var array<int, int> $groupLevels */
            $groupLevels = Group::query()
                ->whereIn('id', $groupIds)
                ->pluck('level_id', 'id')
                ->all();

            /** @var Collection<int, LearningProgress> $existingProgress */
            $existingProgress = $user->learningProgress()
                ->whereIn('group_id', $groupIds)
                ->get()
                ->keyBy('group_id');

            $syncedCount = 0;
            $hasStudiedToday = false;
            $tz = $this->normalizeTimeZone->handle($timezone);
            $nowUtc = ($now ?? now())->toImmutable()->utc();
            $todayDate = $nowUtc->setTimezone($tz)->toDateString();
            $maxAllowedReviewedAt = $nowUtc->addMinutes(5);

            foreach ($localProgress as $item) {
                $groupId = (int) $item['group_id'];
                if (! isset($groupLevels[$groupId])) {
                    continue;
                }

                $levelId = (int) $groupLevels[$groupId];
                $localStage = (int) $item['stage'];
                $lastScore = (int) $item['last_score'];
                $lastReviewedAt = Carbon::parse($item['last_reviewed_at'])->toImmutable()->utc();
                if ($lastReviewedAt->greaterThan($maxAllowedReviewedAt)) {
                    $lastReviewedAt = $nowUtc;
                }

                if ($lastReviewedAt->setTimezone($tz)->toDateString() >= $todayDate) {
                    $hasStudiedToday = true;
                }

                $nextReviewAt = isset($item['next_review_at'])
                    ? Carbon::parse($item['next_review_at'])->toImmutable()->utc()
                    : null;

                $lastPassed = LearningProgress::inferLastPassed(
                    $localStage,
                    $lastScore,
                    $lastReviewedAt,
                    $nextReviewAt,
                );

                /** @var LearningProgress|null $remote */
                $remote = $existingProgress->get($groupId);

                if ($remote === null) {
                    $created = $user->learningProgress()->create([
                        'level_id' => $levelId,
                        'group_id' => $groupId,
                        'stage' => $localStage,
                        'last_score' => $lastScore,
                        'last_passed' => $lastPassed,
                        'last_reviewed_at' => $lastReviewedAt,
                        'next_review_at' => $nextReviewAt,
                    ]);

                    $existingProgress->put($groupId, $created);
                    $syncedCount++;

                    continue;
                }

                if ($localStage > $remote->stage) {
                    $remote->update([
                        'level_id' => $levelId,
                        'stage' => $localStage,
                        'last_score' => $lastScore,
                        'last_passed' => $lastPassed,
                        'last_reviewed_at' => $lastReviewedAt,
                        'next_review_at' => $nextReviewAt,
                    ]);

                    $syncedCount++;
                }
            }

            if ($hasStudiedToday) {
                $this->recordTodayCheckIn->handle($user, $nowUtc, $tz);
            }

            return $syncedCount;
        });
    }
}
