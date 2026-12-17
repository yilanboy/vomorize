<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Group;
use App\Models\LearningProgress;
use Illuminate\Database\Eloquent\Collection;

/**
 * @phpstan-type RecommendedNextGroup array{
 *     group_id: int,
 *     level_id: int,
 *     group_sequence: int,
 *     group_title: string,
 *     start_url: string,
 * }
 */
readonly class GetRecommendedNextGroup
{
    /**
     * Find the next unstarted group anchored to the user's most recently active level.
     *
     * @param  Collection<int, LearningProgress>  $userProgress
     * @return RecommendedNextGroup|null
     */
    public function handle(Collection $userProgress): ?array
    {
        $startedGroupIds = $userProgress->pluck('group_id')->all();
        $activeLevelId = $this->resolveActiveLevelId($userProgress);

        /** @var Group|null $nextGroup */
        $nextGroup = Group::query()
            ->with('level.translation')
            ->when($activeLevelId !== null, static fn ($query) => $query->where('level_id', '>=', $activeLevelId))
            ->when($startedGroupIds !== [], static fn ($query) => $query->whereNotIn('id', $startedGroupIds))
            ->orderBy('level_id')
            ->orderBy('sequence')
            ->first();

        if ($nextGroup === null) {
            return null;
        }

        return [
            'group_id' => $nextGroup->id,
            'level_id' => $nextGroup->level_id,
            'group_sequence' => $nextGroup->sequence,
            'group_title' => $nextGroup->displayTitle(),
            'start_url' => route('groups.intro', ['group' => $nextGroup->id], false),
        ];
    }

    /**
     * @param  Collection<int, LearningProgress>  $userProgress
     */
    private function resolveActiveLevelId(Collection $userProgress): ?int
    {
        if ($userProgress->isEmpty()) {
            return null;
        }

        $latestProgress = $userProgress
            ->sortByDesc(static fn (LearningProgress $progress): array => [
                $progress->last_reviewed_at->timestamp,
                $progress->id,
            ])
            ->first();

        return $latestProgress instanceof LearningProgress ? $latestProgress->level_id : null;
    }
}
