<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\QuizType;
use App\Models\Vocabulary;
use Illuminate\Support\Collection;

/**
 * @phpstan-import-type QuizQuestionPayload from GenerateCustomQuizSession
 */
readonly class BuildStandardQuizQuestion
{
    /**
     * Build a standard multiple-choice question (random core type with optional non-audio fallback,
     * or a fixed quiz type without fallback).
     *
     * @param  Collection<int, Vocabulary>  $groupVocabularies
     * @return array{
     *     quiz: QuizQuestionPayload,
     *     fallback_quiz: QuizQuestionPayload|null,
     * }
     */
    public function handle(Vocabulary $target, Collection $groupVocabularies, ?QuizType $fixedType = null): array
    {
        $standardQuizTypes = QuizType::coreTypes();
        $selectedType = $fixedType ?? $standardQuizTypes[random_int(0, count($standardQuizTypes) - 1)];
        $quiz = $this->buildQuestion($target, $groupVocabularies, $selectedType);

        $fallbackQuiz = null;
        if ($fixedType === null && $selectedType === QuizType::AudioToDefinition) {
            $nonAudioTypes = [QuizType::WordToDefinition, QuizType::DefinitionToWord];
            $fallbackType = $nonAudioTypes[random_int(0, 1)];
            $fallbackQuiz = $this->buildQuestion($target, $groupVocabularies, $fallbackType);
        }

        return [
            'quiz' => $quiz,
            'fallback_quiz' => $fallbackQuiz,
        ];
    }

    /**
     * Build a multiple-choice quiz question with 3 distractors chosen from the same group.
     *
     * @param  Collection<int, Vocabulary>  $groupVocabularies
     * @return QuizQuestionPayload
     */
    private function buildQuestion(Vocabulary $target, Collection $groupVocabularies, QuizType $type): array
    {
        $distractors = $groupVocabularies
            ->filter(static fn (Vocabulary $v): bool => $v->id !== $target->id)
            ->shuffle()
            ->take(3)
            ->values();

        $options = $distractors
            ->prepend($target)
            ->shuffle()
            ->values()
            ->map(static fn (Vocabulary $v): array => [
                'id' => $v->id,
                'text' => $type === QuizType::DefinitionToWord ? $v->word : $v->definition,
                'part_of_speech' => $v->part_of_speech,
                'word' => $v->word,
                'definition' => $v->definition,
            ])
            ->all();

        $stem = match ($type) {
            QuizType::WordToDefinition => $target->word,
            QuizType::DefinitionToWord, QuizType::Spelling => $target->definition,
            QuizType::AudioToDefinition, QuizType::SentenceCloze => '',
        };

        return [
            'quiz_type' => $type->value,
            'stem' => $stem,
            'audio_url' => $target->word_audio_url,
            'options' => $options,
            'correct_option_id' => $target->id,
        ];
    }
}
