<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\QuizSessionData;
use App\Data\QuizStepData;
use App\Data\VocabularyData;
use App\Enums\QuizType;
use App\Models\User;

readonly class GenerateStandardQuizSession
{
    public function __construct(
        private SampleVocabulariesWithGroupPools $sampleVocabulariesWithGroupPools,
        private BuildMultipleChoiceQuestion $buildMultipleChoiceQuestion,
    ) {}

    /**
     * Generate a standard custom quiz session mixing core multiple-choice question types.
     *
     * @param  array<int, int>  $guestGroupIds
     */
    public function handle(
        int $questionCount,
        ?User $user = null,
        array $guestGroupIds = [],
    ): QuizSessionData {
        ['targets' => $targets, 'group_pools' => $groupPools] = $this->sampleVocabulariesWithGroupPools->handle(
            $questionCount,
            $user,
            $guestGroupIds,
        );

        $coreTypes = QuizType::coreTypes();
        $nonAudioTypes = [QuizType::WordToDefinition, QuizType::DefinitionToWord];

        /** @var array<int, VocabularyData> $vocabulariesById */
        $vocabulariesById = [];
        /** @var array<int, QuizStepData> $rawSteps */
        $rawSteps = [];

        foreach ($targets as $target) {
            $vocabulariesById[$target->id] = $target;
            $groupPool = $groupPools[$target->groupId] ?? [];

            $selectedType = $coreTypes[random_int(0, count($coreTypes) - 1)];
            $fallbackQuiz = null;

            if ($selectedType === QuizType::AudioToDefinition) {
                $fallbackType = $nonAudioTypes[random_int(0, 1)];
                $fallbackQuiz = $this->buildMultipleChoiceQuestion->handle($target, $groupPool, $fallbackType);
            }

            $rawSteps[] = QuizStepData::quiz(
                vocabularyId: $target->id,
                quiz: $this->buildMultipleChoiceQuestion->handle($target, $groupPool, $selectedType),
                fallbackQuiz: $fallbackQuiz,
            );
        }

        return QuizSessionData::fromSteps($vocabulariesById, $rawSteps, 'custom-quiz', count($rawSteps));
    }
}
