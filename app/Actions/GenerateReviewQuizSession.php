<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\QuizType;
use App\Models\Group;
use App\Models\Vocabulary;
use App\Services\CloudflareCdnService;

/**
 * @phpstan-import-type StandardQuizQuestionPayload from BuildStandardQuizQuestion
 *
 * @phpstan-type RawQuizStep array{
 *     kind: 'quiz',
 *     vocabulary: Vocabulary,
 *     quiz: StandardQuizQuestionPayload,
 *     fallback_quiz: StandardQuizQuestionPayload|null,
 * }
 * @phpstan-type SessionStep array{
 *     id: string,
 *     step_index: int,
 *     kind: 'quiz',
 *     vocabulary: Vocabulary,
 *     quiz: StandardQuizQuestionPayload,
 *     fallback_quiz: StandardQuizQuestionPayload|null,
 * }
 */
readonly class GenerateReviewQuizSession
{
    private const int MIN_SEPARATION = 3;

    public function __construct(
        private GetGroupVocabularies $getGroupVocabularies,
        private BuildStandardQuizQuestion $buildStandardQuizQuestion,
    ) {}

    /**
     * Generate the Stage 2~6 review quiz session.
     * Each group vocabulary is tested twice with 2 distinct quiz types,
     * and the two occurrences of the same word are separated by at least MIN_SEPARATION other questions.
     *
     * @return array{
     *     steps: array<int, SessionStep>,
     *     correct_audio_url: string,
     *     wrong_audio_url: string,
     * }
     */
    public function handle(Group $group): array
    {
        $vocabularies = $this->getGroupVocabularies->handle($group);

        if ($vocabularies->count() < Group::VOCABULARY_PER_GROUP) {
            return [
                'steps' => [],
                ...CloudflareCdnService::quizAudioUrls(),
            ];
        }

        /** @var array<int, RawQuizStep> $round1Raw */
        $round1Raw = [];

        /** @var array<int, RawQuizStep> $round2Raw */
        $round2Raw = [];

        foreach ($vocabularies as $vocab) {
            $cases = QuizType::coreTypes();
            /** @var array<int, QuizType> $selectedTypes */
            $selectedTypes = collect($cases)->shuffle()->take(2)->values()->all();
            $remainingType = collect($cases)->first(fn (QuizType $t): bool => ! in_array($t, $selectedTypes, true));

            $round1Quiz = $this->buildStandardQuizQuestion->buildForType($vocab, $vocabularies, $selectedTypes[0]);
            $round1Fallback =
                $selectedTypes[0] === QuizType::AudioToDefinition && $remainingType instanceof QuizType
                    ? $this->buildStandardQuizQuestion->buildForType($vocab, $vocabularies, $remainingType)
                    : null;

            $round2Quiz = $this->buildStandardQuizQuestion->buildForType($vocab, $vocabularies, $selectedTypes[1]);
            $round2Fallback =
                $selectedTypes[1] === QuizType::AudioToDefinition && $remainingType instanceof QuizType
                    ? $this->buildStandardQuizQuestion->buildForType($vocab, $vocabularies, $remainingType)
                    : null;

            $round1Raw[] = [
                'kind' => 'quiz',
                'vocabulary' => $vocab,
                'quiz' => $round1Quiz,
                'fallback_quiz' => $round1Fallback,
            ];

            $round2Raw[] = [
                'kind' => 'quiz',
                'vocabulary' => $vocab,
                'quiz' => $round2Quiz,
                'fallback_quiz' => $round2Fallback,
            ];
        }

        /** @var array<int, RawQuizStep> $firstHalf */
        $firstHalf = collect($round1Raw)->shuffle()->values()->all();

        $guardCount = min(self::MIN_SEPARATION, intdiv(count($firstHalf), 2));
        $tailVocabIds = array_map(
            static fn (array $step): int => $step['vocabulary']->id,
            array_slice($firstHalf, -$guardCount),
        );

        $safeForPrefix = collect($round2Raw)
            ->filter(fn (array $step): bool => ! in_array($step['vocabulary']->id, $tailVocabIds, true))
            ->shuffle()
            ->values();

        $delayedForSuffix = collect($round2Raw)
            ->filter(fn (array $step): bool => in_array($step['vocabulary']->id, $tailVocabIds, true))
            ->values();

        /** @var array<int, RawQuizStep> $secondHalfPrefix */
        $secondHalfPrefix = $safeForPrefix->take($guardCount)->values()->all();

        /** @var array<int, RawQuizStep> $secondHalfSuffix */
        $secondHalfSuffix = $safeForPrefix
            ->slice($guardCount)
            ->concat($delayedForSuffix)
            ->shuffle()
            ->values()
            ->all();

        /** @var array<int, RawQuizStep> $rawSteps */
        $rawSteps = array_merge($firstHalf, $secondHalfPrefix, $secondHalfSuffix);

        $steps = [];
        foreach ($rawSteps as $index => $step) {
            $stepIndex = $index + 1;
            $vocabId = $step['vocabulary']->id;
            $steps[] = [
                'id' => "step-{$stepIndex}-quiz-{$vocabId}",
                'step_index' => $stepIndex,
                'kind' => 'quiz',
                'vocabulary' => $step['vocabulary'],
                'quiz' => $step['quiz'],
                'fallback_quiz' => $step['fallback_quiz'],
            ];
        }

        return [
            'steps' => $steps,
            ...CloudflareCdnService::quizAudioUrls(),
        ];
    }
}
