<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\QuizStepData;
use App\Data\VocabularyData;
use App\Enums\QuizType;

readonly class BuildDistinctQuizQuestionPair
{
    public function __construct(
        private BuildMultipleChoiceQuestion $buildMultipleChoiceQuestion,
    ) {}

    /**
     * Build two distinct core-type quiz steps for the same target vocabulary, attaching
     * the third non-audio type as fallback whenever AudioToDefinition is selected.
     *
     * @param  array<int, VocabularyData>  $groupPool
     * @return array{0: QuizStepData, 1: QuizStepData}
     */
    public function handle(VocabularyData $target, array $groupPool): array
    {
        $coreTypes = QuizType::coreTypes();

        /** @var array<int, QuizType> $selectedTypes */
        $selectedTypes = collect($coreTypes)->shuffle()->take(2)->values()->all();
        $remainingType = collect($coreTypes)->first(
            static fn (QuizType $type): bool => ! in_array($type, $selectedTypes, true),
        );

        $pair = [];
        foreach ($selectedTypes as $type) {
            $fallbackQuiz = $type === QuizType::AudioToDefinition && $remainingType instanceof QuizType
                ? $this->buildMultipleChoiceQuestion->handle($target, $groupPool, $remainingType)
                : null;

            $pair[] = QuizStepData::quiz(
                vocabularyId: $target->id,
                quiz: $this->buildMultipleChoiceQuestion->handle($target, $groupPool, $type),
                fallbackQuiz: $fallbackQuiz,
            );
        }

        return [$pair[0], $pair[1]];
    }
}
