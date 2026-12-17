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
 * @phpstan-type RawStep array{
 *     kind: 'intro'|'quiz',
 *     vocabulary: Vocabulary,
 *     quiz: StandardQuizQuestionPayload|null,
 *     fallback_quiz?: StandardQuizQuestionPayload|null,
 * }
 * @phpstan-type SessionStep array{
 *     id: string,
 *     step_index: int,
 *     kind: 'intro'|'quiz',
 *     vocabulary: Vocabulary,
 *     quiz: StandardQuizQuestionPayload|null,
 *     fallback_quiz: StandardQuizQuestionPayload|null,
 * }
 */
readonly class GenerateStage1Session
{
    public function __construct(
        private GetGroupVocabularies $getGroupVocabularies,
        private BuildStandardQuizQuestion $buildStandardQuizQuestion,
    ) {}

    /**
     * Generate the Stage 1 intro and spaced retrieval quiz session.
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

        /** @var array<int, array{0: array{quiz: StandardQuizQuestionPayload, fallback_quiz: StandardQuizQuestionPayload|null}, 1: array{quiz: StandardQuizQuestionPayload, fallback_quiz: StandardQuizQuestionPayload|null}}> $quizzesByWordIndex */
        $quizzesByWordIndex = [];

        foreach ($vocabularies as $i => $vocab) {
            $cases = QuizType::coreTypes();
            /** @var array<int, QuizType> $selectedTypes */
            $selectedTypes = collect($cases)->shuffle()->take(2)->values()->all();
            $remainingType = collect($cases)->first(fn (QuizType $t): bool => ! in_array($t, $selectedTypes, true));

            $quizzes = [];
            foreach ($selectedTypes as $type) {
                $quizPayload = $this->buildStandardQuizQuestion->buildForType($vocab, $vocabularies, $type);
                $fallbackPayload = ($type === QuizType::AudioToDefinition && $remainingType instanceof QuizType)
                    ? $this->buildStandardQuizQuestion->buildForType($vocab, $vocabularies, $remainingType)
                    : null;

                $quizzes[] = [
                    'quiz' => $quizPayload,
                    'fallback_quiz' => $fallbackPayload,
                ];
            }

            $quizzesByWordIndex[$i] = [$quizzes[0], $quizzes[1]];
        }

        /** @var array<int, RawStep> $rawSteps */
        $rawSteps = [];

        $pairs = array_chunk(range(0, $vocabularies->count() - 1), 2);

        foreach ($pairs as $pairIndex => $pair) {
            foreach ($pair as $wordIndex) {
                $rawSteps[] = [
                    'kind' => 'intro',
                    'vocabulary' => $vocabularies[$wordIndex],
                    'quiz' => null,
                    'fallback_quiz' => null,
                ];
            }

            /** @var array<int, RawStep> $roundQuizzes */
            $roundQuizzes = [];

            foreach ($pair as $wordIndex) {
                $roundQuizzes[] = [
                    'kind' => 'quiz',
                    'vocabulary' => $vocabularies[$wordIndex],
                    'quiz' => $quizzesByWordIndex[$wordIndex][0]['quiz'],
                    'fallback_quiz' => $quizzesByWordIndex[$wordIndex][0]['fallback_quiz'],
                ];
            }

            if ($pairIndex > 0) {
                foreach ($pairs[$pairIndex - 1] as $prevWordIndex) {
                    $roundQuizzes[] = [
                        'kind' => 'quiz',
                        'vocabulary' => $vocabularies[$prevWordIndex],
                        'quiz' => $quizzesByWordIndex[$prevWordIndex][1]['quiz'],
                        'fallback_quiz' => $quizzesByWordIndex[$prevWordIndex][1]['fallback_quiz'],
                    ];
                }
            }

            /** @var array<int, RawStep> $shuffledRound */
            $shuffledRound = collect($roundQuizzes)->shuffle()->all();
            array_push($rawSteps, ...$shuffledRound);
        }

        /** @var array<int, RawStep> $finalQuizzes */
        $finalQuizzes = [];
        foreach ($pairs[array_key_last($pairs)] as $wordIndex) {
            $finalQuizzes[] = [
                'kind' => 'quiz',
                'vocabulary' => $vocabularies[$wordIndex],
                'quiz' => $quizzesByWordIndex[$wordIndex][1]['quiz'],
                'fallback_quiz' => $quizzesByWordIndex[$wordIndex][1]['fallback_quiz'],
            ];
        }

        /** @var array<int, RawStep> $shuffledFinal */
        $shuffledFinal = collect($finalQuizzes)->shuffle()->all();
        array_push($rawSteps, ...$shuffledFinal);

        // Map into final steps with 1-based indexing and unique IDs
        $steps = [];
        foreach ($rawSteps as $index => $step) {
            $stepIndex = $index + 1;
            $vocabId = $step['vocabulary']->id;
            $steps[] = [
                'id' => "step-{$stepIndex}-{$step['kind']}-{$vocabId}",
                'step_index' => $stepIndex,
                'kind' => $step['kind'],
                'vocabulary' => $step['vocabulary'],
                'quiz' => $step['quiz'],
                'fallback_quiz' => $step['fallback_quiz'] ?? null,
            ];
        }

        return [
            'steps' => $steps,
            ...CloudflareCdnService::quizAudioUrls(),
        ];
    }
}
