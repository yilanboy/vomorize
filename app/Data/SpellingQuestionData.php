<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\QuizType;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
readonly class SpellingQuestionData implements Arrayable, JsonSerializable
{
    public function __construct(
        public int $blankStart,
        public int $blankLength,
    ) {}

    /**
     * @return array{quiz_type: string, blank_start: int, blank_length: int}
     */
    public function toArray(): array
    {
        return [
            'quiz_type' => QuizType::Spelling->value,
            'blank_start' => $this->blankStart,
            'blank_length' => $this->blankLength,
        ];
    }

    /**
     * @return array{quiz_type: string, blank_start: int, blank_length: int}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
