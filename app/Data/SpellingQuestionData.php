<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\QuizType;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @phpstan-type SpellingSlotArray array{is_blank: bool, char: string}
 * @phpstan-type SpellingTileArray array{slot_index: int, char: string}
 *
 * @implements Arrayable<string, mixed>
 */
readonly class SpellingQuestionData implements Arrayable, JsonSerializable
{
    /**
     * @param  array<int, SpellingSlotArray>  $slots
     * @param  array<int, SpellingTileArray>  $tiles
     */
    public function __construct(
        public string $stem,
        public string $audioUrl,
        public string $targetWord,
        public array $slots,
        public array $tiles,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'quiz_type' => QuizType::Spelling->value,
            'stem' => $this->stem,
            'audio_url' => $this->audioUrl,
            'target_word' => $this->targetWord,
            'slots' => $this->slots,
            'tiles' => $this->tiles,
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
