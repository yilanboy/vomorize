<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\MultipleChoiceQuestionData;
use App\Data\VocabularyData;
use App\Enums\QuizType;

/**
 * @phpstan-import-type QuizOptionArray from MultipleChoiceQuestionData
 */
readonly class BuildMultipleChoiceQuestion
{
    /**
     * Build a single multiple-choice question with distractors chosen from the same group.
     *
     * @param  array<int, VocabularyData>  $groupPool
     */
    public function handle(VocabularyData $target, array $groupPool, QuizType $type): MultipleChoiceQuestionData
    {
        $distractors = collect($groupPool)
            ->filter(static fn (VocabularyData $vocab): bool => $vocab->id !== $target->id)
            ->shuffle()
            ->take(QuizType::DISTRACTOR_COUNT)
            ->values();

        /** @var array<int, QuizOptionArray> $options */
        $options = $distractors
            ->prepend($target)
            ->shuffle()
            ->values()
            ->map(static fn (VocabularyData $vocab): array => [
                'id' => $vocab->id,
                'text' => $type === QuizType::DefinitionToWord ? $vocab->word : $vocab->definition,
            ])
            ->all();

        return new MultipleChoiceQuestionData(
            quizType: $type,
            options: $options,
        );
    }
}
