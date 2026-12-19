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
        public array $options,
    ) {}

    /**
     * @return array{quiz_type: string, options: array<int, QuizOptionArray>}
     */
    public function toArray(): array
    {
        return [
            'quiz_type' => $this->quizType->value,
            'options' => $this->options,
        ];
    }

    /**
     * @return array{quiz_type: string, options: array<int, QuizOptionArray>}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
