<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\QuizSessionData;
use App\Data\QuizStepData;
use App\Data\VocabularyData;
use App\Models\Group;

readonly class GenerateIntroSession
{
    public function __construct(
        private GetGroupVocabularies $getGroupVocabularies,
        private BuildDistinctQuizQuestionPair $buildDistinctQuizQuestionPair,
    ) {}

    /**
     * Generate the Stage 1 intro and spaced retrieval quiz session.
     */
    public function handle(Group $group): QuizSessionData
    {
        $vocabularies = $this->getGroupVocabularies->handle($group);

        if (count($vocabularies) < Group::VOCABULARY_PER_GROUP) {
            return QuizSessionData::empty();
        }

        /** @var array<int, VocabularyData> $vocabulariesById */
        $vocabulariesById = [];
        /** @var array<int, array{0: QuizStepData, 1: QuizStepData}> $pairsByWordIndex */
        $pairsByWordIndex = [];

        foreach ($vocabularies as $index => $vocab) {
            $vocabulariesById[$vocab->id] = $vocab;
            $pairsByWordIndex[$index] = $this->buildDistinctQuizQuestionPair->handle($vocab, $vocabularies);
        }

        $rawSteps = $this->buildInterleavedSteps($vocabularies, $pairsByWordIndex);

        return QuizSessionData::fromSteps($vocabulariesById, $rawSteps);
    }

    /**
     * @param  array<int, VocabularyData>  $vocabularies
     * @param  array<int, array{0: QuizStepData, 1: QuizStepData}>  $pairsByWordIndex
     * @return array<int, QuizStepData>
     */
    private function buildInterleavedSteps(array $vocabularies, array $pairsByWordIndex): array
    {
        /** @var array<int, QuizStepData> $rawSteps */
        $rawSteps = [];
        $wordPairs = array_chunk(range(0, count($vocabularies) - 1), 2);

        foreach ($wordPairs as $pairIndex => $wordPair) {
            foreach ($wordPair as $wordIndex) {
                $rawSteps[] = QuizStepData::intro($vocabularies[$wordIndex]->id);
            }

            $roundQuizzes = $this->buildRoundQuizzes($wordPairs, $pairIndex, $pairsByWordIndex);
            array_push($rawSteps, ...$this->shuffleSteps($roundQuizzes));
        }

        $lastPair = $wordPairs[array_key_last($wordPairs)];
        $finalQuizzes = array_map(
            static fn (int $wordIndex): QuizStepData => $pairsByWordIndex[$wordIndex][1],
            $lastPair,
        );
        array_push($rawSteps, ...$this->shuffleSteps($finalQuizzes));

        return $rawSteps;
    }

    /**
     * @param  array<int, array<int, int>>  $wordPairs
     * @param  array<int, array{0: QuizStepData, 1: QuizStepData}>  $pairsByWordIndex
     * @return array<int, QuizStepData>
     */
    private function buildRoundQuizzes(array $wordPairs, int $pairIndex, array $pairsByWordIndex): array
    {
        $roundQuizzes = [];

        foreach ($wordPairs[$pairIndex] as $wordIndex) {
            $roundQuizzes[] = $pairsByWordIndex[$wordIndex][0];
        }

        if ($pairIndex > 0) {
            foreach ($wordPairs[$pairIndex - 1] as $prevWordIndex) {
                $roundQuizzes[] = $pairsByWordIndex[$prevWordIndex][1];
            }
        }

        return $roundQuizzes;
    }

    /**
     * @param  array<int, QuizStepData>  $steps
     * @return array<int, QuizStepData>
     */
    private function shuffleSteps(array $steps): array
    {
        return collect($steps)->shuffle()->all();
    }
}
