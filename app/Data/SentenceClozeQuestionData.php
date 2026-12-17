<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\QuizType;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @phpstan-type SentenceSegmentArray array{type: 'text'|'blank', text: string}
 *
 * @phpstan-import-type QuizOptionArray from MultipleChoiceQuestionData
 *
 * @implements Arrayable<string, mixed>
 */
readonly class SentenceClozeQuestionData implements Arrayable, JsonSerializable
{
    /**
     * @param  array<int, QuizOptionArray>  $options
     * @param  array<int, SentenceSegmentArray>  $sentenceSegments
     */
    public function __construct(
        public string $stem,
        public array $options,
        public int $correctOptionId,
        public array $sentenceSegments,
        public ?string $sentenceTranslation = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $payload = [
            'quiz_type' => QuizType::SentenceCloze->value,
            'stem' => $this->stem,
            'audio_url' => '',
            'options' => $this->options,
            'correct_option_id' => $this->correctOptionId,
            'sentence_segments' => $this->sentenceSegments,
        ];

        if ($this->sentenceTranslation !== null) {
            $payload['sentence_translation'] = $this->sentenceTranslation;
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
