<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type SyncProgressItem array{
 *     group_id: int,
 *     level_id?: int,
 *     stage: int,
 *     last_score: int,
 *     last_reviewed_at: string,
 *     next_review_at?: string|null,
 * }
 * @phpstan-type SyncClock array{
 *     tz: string,
 *     now_utc: CarbonImmutable,
 *     today_date: string,
 * }
 */
readonly class SyncLearningProgress
{
    public function __construct(
        private RecordTodayCheckIn $recordTodayCheckIn,
        private NormalizeTimeZone $normalizeTimeZone,
        private InferLastPassed $inferLastPassed,
    ) {}

    /**
     * @param  array<int, SyncProgressItem>  $localProgress
     */
    public function handle(
        User $user,
        array $localProgress,
        string $timezone = 'UTC',
    ): int {
        return DB::transaction(function () use ($user, $localProgress, $timezone): int {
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
            $nowUtc = now()->toImmutable()->utc();
            $syncClock = [
                'tz' => $tz,
                'now_utc' => $nowUtc,
                'today_date' => $nowUtc->setTimezone($tz)->toDateString(),
            ];

            foreach ($localProgress as $item) {
                $groupId = (int) $item['group_id'];
                if (! array_key_exists($groupId, $groupLevels)) {
                    continue;
                }

                $outcome = $this->syncSingleProgress(
                    $user,
                    $item,
                    (int) $groupLevels[$groupId],
                    $existingProgress,
                    $syncClock,
                );

                if ($outcome['synced']) {
                    $syncedCount++;
                }

                if ($outcome['studied_today']) {
                    $hasStudiedToday = true;
                }
            }

            if ($hasStudiedToday) {
                $this->recordTodayCheckIn->handle($user, $tz, $nowUtc);
            }

            return $syncedCount;
        });
    }

    /**
     * @param  SyncProgressItem  $item
     * @param  Collection<int, LearningProgress>  $existingProgress
     * @param  SyncClock  $syncClock
     * @return array{synced: bool, studied_today: bool}
     */
    private function syncSingleProgress(
        User $user,
        array $item,
        int $levelId,
        Collection $existingProgress,
        array $syncClock,
    ): array {
        $groupId = (int) $item['group_id'];
        $localStage = (int) $item['stage'];
        $lastScore = (int) $item['last_score'];
        $lastReviewedAt = $this->clampReviewedAt(
            Carbon::parse($item['last_reviewed_at'])->toImmutable()->utc(),
            $syncClock['now_utc'],
        );
        $studiedToday = $lastReviewedAt->setTimezone($syncClock['tz'])->toDateString() >= $syncClock['today_date'];

        $rawNextReviewAt = $item['next_review_at'] ?? null;
        $nextReviewAt = $rawNextReviewAt !== null
            ? Carbon::parse($rawNextReviewAt)->toImmutable()->utc()
            : null;

        $attributes = [
            'level_id' => $levelId,
            'stage' => $localStage,
            'last_score' => $lastScore,
            'last_passed' => $this->inferLastPassed->handle(
                $localStage,
                $lastScore,
                $lastReviewedAt,
                $nextReviewAt,
            ),
            'last_reviewed_at' => $lastReviewedAt,
            'next_review_at' => $nextReviewAt,
        ];

        $remote = $existingProgress->get($groupId);

        if ($remote === null) {
            $created = $user->learningProgress()->create([
                'group_id' => $groupId,
                ...$attributes,
            ]);
            $existingProgress->put($groupId, $created);

            return ['synced' => true, 'studied_today' => $studiedToday];
        }

        if ($localStage <= $remote->stage) {
            return ['synced' => false, 'studied_today' => $studiedToday];
        }

        $remote->update($attributes);

        return ['synced' => true, 'studied_today' => $studiedToday];
    }

    private function clampReviewedAt(CarbonImmutable $lastReviewedAt, CarbonImmutable $nowUtc): CarbonImmutable
    {
        $maxAllowed = $nowUtc->addMinutes(5);

        return $lastReviewedAt->greaterThan($maxAllowed) ? $nowUtc : $lastReviewedAt;
    }
}
