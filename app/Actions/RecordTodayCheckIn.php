<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\User;
use Carbon\CarbonInterface;

readonly class RecordTodayCheckIn
{
    public function __construct(
        private NormalizeTimeZone $normalizeTimeZone,
    ) {}

    /**
     * Record daily study check-in and update consecutive streaks.
     */
    public function handle(User $user, ?CarbonInterface $now = null, string $timezone = 'UTC'): void
    {
        $nowUtc = ($now ?? now())->toImmutable()->utc();
        $tz = $this->normalizeTimeZone->handle($timezone);
        $nowLocal = $nowUtc->setTimezone($tz);
        $lastStudiedDate = $user->last_studied_date
            ?->toImmutable()
            ->setTimezone($tz)
            ->toDateString();

        if ($lastStudiedDate === $nowLocal->toDateString()) {
            return;
        }

        $newCurrentStreak = $lastStudiedDate === $nowLocal->subDay()->toDateString()
            ? $user->current_streak + 1
            : 1;

        $user->update([
            'current_streak' => $newCurrentStreak,
            'longest_streak' => max($user->longest_streak, $newCurrentStreak),
            'last_studied_date' => $nowUtc,
        ]);
    }
}
