<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\QuizType;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @phpstan-type ClozeOptionArray array{id: int, text: string}
 * @phpstan-type SentenceSegmentArray array{type: 'text'|'blank', text: string}
 *
 * @implements Arrayable<string, mixed>
 */
readonly class SentenceClozeQuestionData implements Arrayable, JsonSerializable
{
    /**
     * @param  array<int, ClozeOptionArray>  $options
     * @param  array<int, SentenceSegmentArray>  $sentenceSegments
     */
    public function __construct(
        public array $options,
        public array $sentenceSegments,
        public ?string $sentenceTranslation = null,
    ) {}

    /**
     * @return array{
     *     quiz_type: string,
     *     options: array<int, ClozeOptionArray>,
     *     sentence_segments: array<int, SentenceSegmentArray>,
     *     sentence_translation?: string,
     * }
     */
    public function toArray(): array
    {
        $payload = [
            'quiz_type' => QuizType::SentenceCloze->value,
            'options' => $this->options,
            'sentence_segments' => $this->sentenceSegments,
        ];

        if ($this->sentenceTranslation !== null) {
            $payload['sentence_translation'] = $this->sentenceTranslation;
        }

        return $payload;
    }

    /**
     * @return array{
     *     quiz_type: string,
     *     options: array<int, ClozeOptionArray>,
     *     sentence_segments: array<int, SentenceSegmentArray>,
     *     sentence_translation?: string,
     * }
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
