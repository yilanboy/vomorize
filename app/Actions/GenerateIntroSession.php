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

        /** @var array<int, QuizStepData> $rawSteps */
        $rawSteps = [];
        $wordPairs = array_chunk(range(0, count($vocabularies) - 1), 2);

        foreach ($wordPairs as $pairIndex => $wordPair) {
            foreach ($wordPair as $wordIndex) {
                $rawSteps[] = QuizStepData::intro($vocabularies[$wordIndex]->id);
            }

            /** @var array<int, QuizStepData> $roundQuizzes */
            $roundQuizzes = [];

            foreach ($wordPair as $wordIndex) {
                $roundQuizzes[] = $pairsByWordIndex[$wordIndex][0];
            }

            if ($pairIndex > 0) {
                foreach ($wordPairs[$pairIndex - 1] as $prevWordIndex) {
                    $roundQuizzes[] = $pairsByWordIndex[$prevWordIndex][1];
                }
            }

            /** @var array<int, QuizStepData> $shuffledRound */
            $shuffledRound = collect($roundQuizzes)->shuffle()->all();
            array_push($rawSteps, ...$shuffledRound);
        }

        /** @var array<int, QuizStepData> $finalQuizzes */
        $finalQuizzes = [];
        foreach ($wordPairs[array_key_last($wordPairs)] as $wordIndex) {
            $finalQuizzes[] = $pairsByWordIndex[$wordIndex][1];
        }

        /** @var array<int, QuizStepData> $shuffledFinal */
        $shuffledFinal = collect($finalQuizzes)->shuffle()->all();
        array_push($rawSteps, ...$shuffledFinal);

        return QuizSessionData::fromSteps($vocabulariesById, $rawSteps);
    }
}
