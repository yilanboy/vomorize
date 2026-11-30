<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\User;
use Carbon\CarbonInterface;

readonly class GetUserStreak
{
    public function __construct(
        private NormalizeTimeZone $normalizeTimeZone,
    ) {}

    /**
     * @return array{
     *     current: int,
     *     longest: int,
     *     is_checked_in_today: bool,
     * }
     */
    public function handle(User $user, string $timezone = 'UTC', ?CarbonInterface $now = null): array
    {
        $tz = $this->normalizeTimeZone->handle($timezone);
        $nowLocal = ($now ?? now())->toImmutable()->setTimezone($tz);
        $lastStudiedDate = $user->last_studied_date
            ?->toImmutable()
            ->setTimezone($tz)
            ->toDateString();

        $isCheckedInToday = $lastStudiedDate === $nowLocal->toDateString();
        $isStreakAlive = $isCheckedInToday || $lastStudiedDate === $nowLocal->subDay()->toDateString();

        return [
            'current' => $isStreakAlive ? ($user->current_streak ?? 0) : 0,
            'longest' => $user->longest_streak ?? 0,
            'is_checked_in_today' => $isCheckedInToday,
        ];
    }
}
