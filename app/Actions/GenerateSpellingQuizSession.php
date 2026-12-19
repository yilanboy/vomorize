<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\QuizSessionData;
use App\Data\QuizStepData;
use App\Data\VocabularyData;
use App\Exceptions\InsufficientQuizVocabularyException;
use App\Models\User;
use App\Models\Vocabulary;

readonly class GenerateSpellingQuizSession
{
    public function __construct(
        private BuildSpellingQuestion $buildSpellingQuestion,
    ) {}

    /**
     * Generate a spelling custom quiz session by hydrating only the sampled target vocabularies.
     *
     * @param  array<int, int>  $guestGroupIds
     *
     * @throws InsufficientQuizVocabularyException
     */
    public function handle(
        int $questionCount,
        ?User $user = null,
        array $guestGroupIds = [],
    ): QuizSessionData {
        if ($questionCount <= 0) {
            throw InsufficientQuizVocabularyException::forQuestionCount($questionCount);
        }

        $eligibleIds = Vocabulary::query()
            ->unlockedFor($user, $guestGroupIds)
            ->toBase()
            ->pluck('vocabularies.id');

        if ($eligibleIds->count() < $questionCount) {
            throw InsufficientQuizVocabularyException::forQuestionCount($questionCount);
        }

        /** @var array<int, int> $targetIds */
        $targetIds = $eligibleIds
            ->shuffle()
            ->take($questionCount)
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        $vocabsById = Vocabulary::query()
            ->with('translation')
            ->whereIn('id', $targetIds)
            ->get()
            ->keyBy('id');

        /** @var array<int, VocabularyData> $vocabulariesById */
        $vocabulariesById = [];
        /** @var array<int, QuizStepData> $rawSteps */
        $rawSteps = [];

        foreach ($targetIds as $targetId) {
            $target = $vocabsById->get($targetId);
            if (! $target instanceof Vocabulary) {
                continue;
            }

            $vocabData = VocabularyData::fromModel($target);
            $vocabulariesById[$target->id] = $vocabData;
            $rawSteps[] = QuizStepData::quiz(
                vocabularyId: $target->id,
                quiz: $this->buildSpellingQuestion->handle($vocabData->word),
            );
        }

        return QuizSessionData::fromSteps($vocabulariesById, $rawSteps, 'custom-quiz', count($rawSteps));
    }
}
