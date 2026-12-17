<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\QuizSessionData;
use App\Data\QuizStepData;
use App\Data\VocabularyData;
use App\Enums\QuizType;
use App\Models\User;

readonly class GenerateListeningQuizSession
{
    public function __construct(
        private SampleVocabulariesWithGroupPools $sampleVocabulariesWithGroupPools,
        private BuildMultipleChoiceQuestion $buildMultipleChoiceQuestion,
    ) {}

    /**
     * Generate a listening-only custom quiz session using AudioToDefinition questions.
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

        /** @var array<int, VocabularyData> $vocabulariesById */
        $vocabulariesById = [];
        /** @var array<int, QuizStepData> $rawSteps */
        $rawSteps = [];

        foreach ($targets as $target) {
            $vocabulariesById[$target->id] = $target;
            $groupPool = $groupPools[$target->groupId] ?? [];

            $rawSteps[] = QuizStepData::quiz(
                vocabularyId: $target->id,
                quiz: $this->buildMultipleChoiceQuestion->handle($target, $groupPool, QuizType::AudioToDefinition),
            );
        }

        return QuizSessionData::fromSteps($vocabulariesById, $rawSteps, 'custom-quiz', count($rawSteps));
    }
}
