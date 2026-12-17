<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Vocabulary;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @phpstan-type VocabularyArray array{
 *     id: int,
 *     group_id: int,
 *     word: string,
 *     part_of_speech: string,
 *     pronunciation: string,
 *     definition: string,
 *     example_sentence: string,
 *     example_translation: string,
 *     word_audio_url: string,
 *     sentence_audio_url: string,
 * }
 *
 * @implements Arrayable<string, int|string>
 */
readonly class VocabularyData implements Arrayable, JsonSerializable
{
    public function __construct(
        public int $id,
        public int $groupId,
        public string $word,
        public string $partOfSpeech,
        public string $pronunciation,
        public string $definition,
        public string $exampleSentence,
        public string $exampleTranslation,
        public string $wordAudioUrl,
        public string $sentenceAudioUrl,
    ) {}

    public static function fromModel(Vocabulary $vocabulary): self
    {
        return new self(
            id: (int) $vocabulary->id,
            groupId: (int) $vocabulary->group_id,
            word: $vocabulary->word,
            partOfSpeech: $vocabulary->part_of_speech,
            pronunciation: $vocabulary->pronunciation,
            definition: $vocabulary->definition,
            exampleSentence: $vocabulary->example_sentence,
            exampleTranslation: $vocabulary->example_translation,
            wordAudioUrl: $vocabulary->word_audio_url,
            sentenceAudioUrl: $vocabulary->sentence_audio_url,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            groupId: (int) $data['group_id'],
            word: (string) $data['word'],
            partOfSpeech: (string) $data['part_of_speech'],
            pronunciation: (string) $data['pronunciation'],
            definition: (string) $data['definition'],
            exampleSentence: (string) $data['example_sentence'],
            exampleTranslation: (string) $data['example_translation'],
            wordAudioUrl: (string) $data['word_audio_url'],
            sentenceAudioUrl: (string) $data['sentence_audio_url'],
        );
    }

    /**
     * @return VocabularyArray
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'group_id' => $this->groupId,
            'word' => $this->word,
            'part_of_speech' => $this->partOfSpeech,
            'pronunciation' => $this->pronunciation,
            'definition' => $this->definition,
            'example_sentence' => $this->exampleSentence,
            'example_translation' => $this->exampleTranslation,
            'word_audio_url' => $this->wordAudioUrl,
            'sentence_audio_url' => $this->sentenceAudioUrl,
        ];
    }

    /**
     * @return VocabularyArray
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
