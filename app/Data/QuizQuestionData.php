<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\QuizType;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @phpstan-type QuizOptionArray array{id: int, text: string}
 * @phpstan-type SentenceSegmentArray array{type: 'text'|'blank', text: string}
 * @phpstan-type SpellingSlotArray array{is_blank: bool, char: string}
 * @phpstan-type SpellingTileArray array{slot_index: int, char: string}
 *
 * @implements Arrayable<string, mixed>
 */
readonly class QuizQuestionData implements Arrayable, JsonSerializable
{
    /**
     * @param  array<int, QuizOptionArray>|null  $options
     * @param  array<int, SentenceSegmentArray>|null  $sentenceSegments
     * @param  array<int, SpellingSlotArray>|null  $slots
     * @param  array<int, SpellingTileArray>|null  $tiles
     */
    private function __construct(
        public QuizType $quizType,
        public string $stem,
        public string $audioUrl,
        public ?array $options = null,
        public ?int $correctOptionId = null,
        public ?array $sentenceSegments = null,
        public ?string $sentenceTranslation = null,
        public ?string $targetWord = null,
        public ?array $slots = null,
        public ?array $tiles = null,
    ) {}

    /**
     * @param  array<int, QuizOptionArray>  $options
     */
    public static function multipleChoice(
        QuizType $quizType,
        string $stem,
        string $audioUrl,
        array $options,
        int $correctOptionId,
    ): self {
        return new self(
            quizType: $quizType,
            stem: $stem,
            audioUrl: $audioUrl,
            options: $options,
            correctOptionId: $correctOptionId,
        );
    }

    /**
     * @param  array<int, QuizOptionArray>  $options
     * @param  array<int, SentenceSegmentArray>  $sentenceSegments
     */
    public static function sentenceCloze(
        string $stem,
        array $options,
        int $correctOptionId,
        array $sentenceSegments,
        ?string $sentenceTranslation = null,
    ): self {
        return new self(
            quizType: QuizType::SentenceCloze,
            stem: $stem,
            audioUrl: '',
            options: $options,
            correctOptionId: $correctOptionId,
            sentenceSegments: $sentenceSegments,
            sentenceTranslation: $sentenceTranslation,
        );
    }

    /**
     * @param  array<int, SpellingSlotArray>  $slots
     * @param  array<int, SpellingTileArray>  $tiles
     */
    public static function spelling(
        string $stem,
        string $audioUrl,
        string $targetWord,
        array $slots,
        array $tiles,
    ): self {
        return new self(
            quizType: QuizType::Spelling,
            stem: $stem,
            audioUrl: $audioUrl,
            targetWord: $targetWord,
            slots: $slots,
            tiles: $tiles,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        if ($this->quizType === QuizType::Spelling) {
            return [
                'quiz_type' => $this->quizType->value,
                'stem' => $this->stem,
                'audio_url' => $this->audioUrl,
                'target_word' => $this->targetWord ?? '',
                'slots' => $this->slots ?? [],
                'tiles' => $this->tiles ?? [],
            ];
        }

        $payload = [
            'quiz_type' => $this->quizType->value,
            'stem' => $this->stem,
            'audio_url' => $this->audioUrl,
            'options' => $this->options ?? [],
            'correct_option_id' => $this->correctOptionId ?? 0,
        ];

        if ($this->quizType === QuizType::SentenceCloze) {
            $payload['sentence_segments'] = $this->sentenceSegments ?? [];

            if ($this->sentenceTranslation !== null) {
                $payload['sentence_translation'] = $this->sentenceTranslation;
            }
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
