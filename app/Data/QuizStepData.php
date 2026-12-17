<?php

declare(strict_types=1);

namespace App\Data;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
readonly class QuizStepData implements Arrayable, JsonSerializable
{
    public function __construct(
        public string $id,
        public int $stepIndex,
        public string $kind,
        public int $vocabularyId,
        public MultipleChoiceQuestionData|SentenceClozeQuestionData|SpellingQuestionData|null $quiz = null,
        public ?MultipleChoiceQuestionData $fallbackQuiz = null,
    ) {}

    public static function intro(int $vocabularyId): self
    {
        return new self(
            id: '',
            stepIndex: 0,
            kind: 'intro',
            vocabularyId: $vocabularyId,
        );
    }

    public static function quiz(
        int $vocabularyId,
        MultipleChoiceQuestionData|SentenceClozeQuestionData|SpellingQuestionData $quiz,
        ?MultipleChoiceQuestionData $fallbackQuiz = null,
    ): self {
        return new self(
            id: '',
            stepIndex: 0,
            kind: 'quiz',
            vocabularyId: $vocabularyId,
            quiz: $quiz,
            fallbackQuiz: $fallbackQuiz,
        );
    }

    public function withPosition(int $stepIndex, string $idSegment): self
    {
        return new self(
            id: "step-{$stepIndex}-{$idSegment}-{$this->vocabularyId}",
            stepIndex: $stepIndex,
            kind: $this->kind,
            vocabularyId: $this->vocabularyId,
            quiz: $this->quiz,
            fallbackQuiz: $this->fallbackQuiz,
        );
    }

    /**
     * @return array{
     *     id: string,
     *     step_index: int,
     *     kind: string,
     *     vocabulary_id: int,
     *     quiz: array<string, mixed>|null,
     *     fallback_quiz: array<string, mixed>|null,
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'step_index' => $this->stepIndex,
            'kind' => $this->kind,
            'vocabulary_id' => $this->vocabularyId,
            'quiz' => $this->quiz?->toArray(),
            'fallback_quiz' => $this->fallbackQuiz?->toArray(),
        ];
    }

    /**
     * @return array{
     *     id: string,
     *     step_index: int,
     *     kind: string,
     *     vocabulary_id: int,
     *     quiz: array<string, mixed>|null,
     *     fallback_quiz: array<string, mixed>|null,
     * }
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
