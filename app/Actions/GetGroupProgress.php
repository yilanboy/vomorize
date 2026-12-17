<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\GroupProgressData;
use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\User;

readonly class GetGroupProgress
{
    public function __construct(
        private DetermineGroupStatus $determineGroupStatus,
    ) {}

    /**
     * Calculate learning progress for an authenticated user on a group.
     */
    public function handle(Group $group, User $user): GroupProgressData
    {
        /** @var LearningProgress|null $progress */
        $progress = $user->learningProgress()->where('group_id', $group->id)->first();
        ['status' => $status, 'cooldown_remaining_seconds' => $cooldownRemainingSeconds] = $this->determineGroupStatus->handle(
            $progress,
            now(),
        );

        return GroupProgressData::fromModel($progress, $status, $cooldownRemainingSeconds);
    }
}
