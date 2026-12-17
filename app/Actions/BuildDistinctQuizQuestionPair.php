<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\QuizType;
use App\Models\Vocabulary;
use Illuminate\Support\Collection;

/**
 * @phpstan-import-type StandardQuizQuestionPayload from BuildStandardQuizQuestion
 *
 * @phpstan-type DistinctQuizQuestionItem array{
 *     quiz: StandardQuizQuestionPayload,
 *     fallback_quiz: StandardQuizQuestionPayload|null,
 * }
 */
readonly class BuildDistinctQuizQuestionPair
{
    public function __construct(
        private BuildStandardQuizQuestion $buildStandardQuizQuestion,
    ) {}

    /**
     * Build two distinct core-type questions for the same target vocabulary, attaching
     * a non-audio fallback question whenever AudioToDefinition is selected.
     *
     * @param  Collection<int, Vocabulary>  $groupVocabularies
     * @return array{0: DistinctQuizQuestionItem, 1: DistinctQuizQuestionItem}
     */
    public function handle(Vocabulary $target, Collection $groupVocabularies): array
    {
        $cases = QuizType::coreTypes();

        /** @var array<int, QuizType> $selectedTypes */
        $selectedTypes = collect($cases)->shuffle()->take(2)->values()->all();
        $remainingType = collect($cases)->first(
            static fn (QuizType $type): bool => ! in_array($type, $selectedTypes, true),
        );

        $pair = [];
        foreach ($selectedTypes as $type) {
            $pair[] = [
                'quiz' => $this->buildStandardQuizQuestion->handle($target, $groupVocabularies, $type)['quiz'],
                'fallback_quiz' => $type === QuizType::AudioToDefinition && $remainingType instanceof QuizType
                    ? $this->buildStandardQuizQuestion->handle($target, $groupVocabularies, $remainingType)['quiz']
                    : null,
            ];
        }

        return [$pair[0], $pair[1]];
    }
}
