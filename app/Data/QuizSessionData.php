<?php

declare(strict_types=1);

namespace App\Data;

use App\Services\CloudflareCdnService;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use stdClass;

/**
 * @implements Arrayable<string, mixed>
 */
readonly class QuizSessionData implements Arrayable, JsonSerializable
{
    /**
     * @param  array<int, VocabularyData>  $vocabularies
     * @param  array<int, QuizStepData>  $steps
     */
    public function __construct(
        public array $vocabularies,
        public array $steps,
        public string $correctAudioUrl,
        public string $wrongAudioUrl,
    ) {}

    public static function empty(): self
    {
        $audioUrls = CloudflareCdnService::quizAudioUrls();

        return new self(
            vocabularies: [],
            steps: [],
            correctAudioUrl: $audioUrls['correct_audio_url'],
            wrongAudioUrl: $audioUrls['wrong_audio_url'],
        );
    }

    /**
     * @param  array<int, VocabularyData>  $vocabulariesById
     * @param  array<int, QuizStepData>  $rawSteps
     */
    public static function fromSteps(
        array $vocabulariesById,
        array $rawSteps,
        ?string $idSegmentOverride = null,
    ): self {
        $steps = [];
        foreach (array_values($rawSteps) as $index => $step) {
            $position = $index + 1;
            $steps[] = $step->withPosition($position, $idSegmentOverride ?? $step->kind);
        }

        $audioUrls = CloudflareCdnService::quizAudioUrls();

        return new self(
            vocabularies: $vocabulariesById,
            steps: $steps,
            correctAudioUrl: $audioUrls['correct_audio_url'],
            wrongAudioUrl: $audioUrls['wrong_audio_url'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $vocabulariesPayload = $this->vocabularies === []
            ? new stdClass
            : array_map(
                static fn (VocabularyData $vocab): array => $vocab->toArray(),
                $this->vocabularies,
            );

        return [
            'vocabularies' => $vocabulariesPayload,
            'steps' => array_map(
                static fn (QuizStepData $step): array => $step->toArray(),
                $this->steps,
            ),
            'correct_audio_url' => $this->correctAudioUrl,
            'wrong_audio_url' => $this->wrongAudioUrl,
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
