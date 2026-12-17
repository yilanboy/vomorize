<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\QuizSessionData;
use App\Data\QuizStepData;
use App\Data\VocabularyData;
use App\Models\Group;

readonly class GenerateReviewQuizSession
{
    private const int MIN_SEPARATION = 3;

    public function __construct(
        private GetGroupVocabularies $getGroupVocabularies,
        private BuildDistinctQuizQuestionPair $buildDistinctQuizQuestionPair,
    ) {}

    /**
     * Generate the Stage 2~6 review quiz session.
     * Each group vocabulary is tested twice with 2 distinct quiz types,
     * and the two occurrences of the same word are separated by at least MIN_SEPARATION other questions.
     */
    public function handle(Group $group): QuizSessionData
    {
        $vocabularies = $this->getGroupVocabularies->handle($group);

        if (count($vocabularies) < Group::VOCABULARY_PER_GROUP) {
            return QuizSessionData::empty();
        }

        /** @var array<int, VocabularyData> $vocabulariesById */
        $vocabulariesById = [];
        /** @var array<int, QuizStepData> $round1 */
        $round1 = [];
        /** @var array<int, QuizStepData> $round2 */
        $round2 = [];

        foreach ($vocabularies as $vocab) {
            $vocabulariesById[$vocab->id] = $vocab;
            [$first, $second] = $this->buildDistinctQuizQuestionPair->handle($vocab, $vocabularies);
            $round1[] = $first;
            $round2[] = $second;
        }

        $rawSteps = $this->scheduleWithMinSeparation($round1, $round2);

        return QuizSessionData::fromSteps($vocabulariesById, $rawSteps);
    }

    /**
     * @param  array<int, QuizStepData>  $round1
     * @param  array<int, QuizStepData>  $round2
     * @return array<int, QuizStepData>
     */
    private function scheduleWithMinSeparation(array $round1, array $round2): array
    {
        $firstHalf = collect($round1)->shuffle()->values();

        $guardCount = min(self::MIN_SEPARATION, intdiv($firstHalf->count(), 2));
        $tailVocabIds = $firstHalf
            ->slice(-$guardCount)
            ->map(static fn (QuizStepData $step): int => $step->vocabularyId)
            ->all();

        [$safeForPrefix, $delayedForSuffix] = collect($round2)->partition(
            static fn (QuizStepData $step): bool => ! in_array($step->vocabularyId, $tailVocabIds, true),
        );

        $shuffledSafe = $safeForPrefix->shuffle()->values();
        $secondHalfPrefix = $shuffledSafe->take($guardCount);
        $secondHalfSuffix = $shuffledSafe
            ->slice($guardCount)
            ->concat($delayedForSuffix)
            ->shuffle()
            ->values();

        return $firstHalf
            ->concat($secondHalfPrefix)
            ->concat($secondHalfSuffix)
            ->all();
    }
}
