<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\QuizType;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @phpstan-type QuizOptionArray array{id: int, text: string}
 *
 * @implements Arrayable<string, mixed>
 */
readonly class MultipleChoiceQuestionData implements Arrayable, JsonSerializable
{
    /**
     * @param  array<int, QuizOptionArray>  $options
     */
    public function __construct(
        public QuizType $quizType,
        public string $stem,
        public string $audioUrl,
        public array $options,
        public int $correctOptionId,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'quiz_type' => $this->quizType->value,
            'stem' => $this->stem,
            'audio_url' => $this->audioUrl,
            'options' => $this->options,
            'correct_option_id' => $this->correctOptionId,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
