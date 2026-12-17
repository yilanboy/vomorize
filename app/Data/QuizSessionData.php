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
        public ?int $questionCount = null,
    ) {}

    public static function empty(?int $questionCount = null): self
    {
        $audioUrls = CloudflareCdnService::quizAudioUrls();

        return new self(
            vocabularies: [],
            steps: [],
            correctAudioUrl: $audioUrls['correct_audio_url'],
            wrongAudioUrl: $audioUrls['wrong_audio_url'],
            questionCount: $questionCount,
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
        ?int $questionCount = null,
    ): self {
        $steps = [];
        foreach (array_values($rawSteps) as $index => $step) {
            $stepIndex = $index + 1;
            $steps[] = $step->withPosition($stepIndex, $idSegmentOverride ?? $step->kind);
        }

        $audioUrls = CloudflareCdnService::quizAudioUrls();

        return new self(
            vocabularies: $vocabulariesById,
            steps: $steps,
            correctAudioUrl: $audioUrls['correct_audio_url'],
            wrongAudioUrl: $audioUrls['wrong_audio_url'],
            questionCount: $questionCount,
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

        $payload = [
            'vocabularies' => $vocabulariesPayload,
            'steps' => array_map(
                static fn (QuizStepData $step): array => $step->toArray(),
                $this->steps,
            ),
            'correct_audio_url' => $this->correctAudioUrl,
            'wrong_audio_url' => $this->wrongAudioUrl,
        ];

        if ($this->questionCount !== null) {
            $payload['question_count'] = $this->questionCount;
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
