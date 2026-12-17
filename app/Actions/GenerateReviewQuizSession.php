<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Group;
use App\Models\Vocabulary;
use App\Services\CloudflareCdnService;
use Illuminate\Support\Collection;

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
        private BuildDistinctQuizQuestionPair $buildDistinctQuizQuestionPair,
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

        [$round1Raw, $round2Raw] = $this->buildQuestionRounds($vocabularies);
        $rawSteps = $this->scheduleWithMinSeparation($round1Raw, $round2Raw);

        return [
            'steps' => $this->numberSteps($rawSteps),
            ...CloudflareCdnService::quizAudioUrls(),
        ];
    }

    /**
     * @param  Collection<int, Vocabulary>  $vocabularies
     * @return array{0: array<int, RawQuizStep>, 1: array<int, RawQuizStep>}
     */
    private function buildQuestionRounds(Collection $vocabularies): array
    {
        /** @var array<int, RawQuizStep> $round1Raw */
        $round1Raw = [];

        /** @var array<int, RawQuizStep> $round2Raw */
        $round2Raw = [];

        foreach ($vocabularies as $vocab) {
            [$first, $second] = $this->buildDistinctQuizQuestionPair->handle($vocab, $vocabularies);

            $round1Raw[] = [
                'kind' => 'quiz',
                'vocabulary' => $vocab,
                'quiz' => $first['quiz'],
                'fallback_quiz' => $first['fallback_quiz'],
            ];

            $round2Raw[] = [
                'kind' => 'quiz',
                'vocabulary' => $vocab,
                'quiz' => $second['quiz'],
                'fallback_quiz' => $second['fallback_quiz'],
            ];
        }

        return [$round1Raw, $round2Raw];
    }

    /**
     * @param  array<int, RawQuizStep>  $round1Raw
     * @param  array<int, RawQuizStep>  $round2Raw
     * @return array<int, RawQuizStep>
     */
    private function scheduleWithMinSeparation(array $round1Raw, array $round2Raw): array
    {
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

        return array_merge($firstHalf, $secondHalfPrefix, $secondHalfSuffix);
    }

    /**
     * @param  array<int, RawQuizStep>  $rawSteps
     * @return array<int, SessionStep>
     */
    private function numberSteps(array $rawSteps): array
    {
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

        return $steps;
    }
}
