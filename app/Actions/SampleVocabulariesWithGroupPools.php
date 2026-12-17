<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\VocabularyData;
use App\Exceptions\InsufficientQuizVocabularyException;
use App\Models\User;
use App\Models\Vocabulary;
use stdClass;

readonly class SampleVocabulariesWithGroupPools
{
    /**
     * Sample N target vocabularies from unlocked groups and hydrate only the touched group pools.
     *
     * @param  array<int, int>  $guestGroupIds
     * @return array{
     *     targets: array<int, VocabularyData>,
     *     group_pools: array<int, array<int, VocabularyData>>,
     * }
     *
     * @throws InsufficientQuizVocabularyException
     */
    public function handle(
        int $questionCount,
        ?User $user = null,
        array $guestGroupIds = [],
    ): array {
        if ($questionCount <= 0) {
            throw InsufficientQuizVocabularyException::forQuestionCount($questionCount);
        }

        $rows = Vocabulary::query()
            ->unlockedFor($user, $guestGroupIds)
            ->toBase()
            ->select(['vocabularies.id as id', 'vocabularies.group_id as group_id'])
            ->get();

        if ($rows->count() < $questionCount) {
            throw InsufficientQuizVocabularyException::forQuestionCount($questionCount);
        }

        $sampledRows = $rows->shuffle()->take($questionCount)->values();

        /** @var array<int, int> $targetIds */
        $targetIds = $sampledRows
            ->map(static fn (stdClass $row): int => (int) $row->id)
            ->all();

        /** @var array<int, int> $touchedGroupIds */
        $touchedGroupIds = $sampledRows
            ->map(static fn (stdClass $row): int => (int) $row->group_id)
            ->unique()
            ->values()
            ->all();

        $allGroupVocabularies = Vocabulary::query()
            ->with('translation')
            ->whereIn('group_id', $touchedGroupIds)
            ->get();

        /** @var array<int, VocabularyData> $vocabDataById */
        $vocabDataById = [];
        /** @var array<int, array<int, VocabularyData>> $groupPools */
        $groupPools = [];

        foreach ($allGroupVocabularies as $vocab) {
            $data = VocabularyData::fromModel($vocab);
            $vocabDataById[$data->id] = $data;
            $groupPools[$data->groupId][] = $data;
        }

        $targets = [];
        foreach ($targetIds as $targetId) {
            if (! isset($vocabDataById[$targetId])) {
                continue;
            }

            $targets[] = $vocabDataById[$targetId];
        }

        return [
            'targets' => $targets,
            'group_pools' => $groupPools,
        ];
    }
}
