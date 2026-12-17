<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\QuizSessionData;
use App\Data\QuizStepData;
use App\Data\VocabularyData;
use App\Exceptions\InsufficientQuizVocabularyException;
use App\Models\SentenceClozeQuestion;
use App\Models\User;
use App\Models\Vocabulary;
use LogicException;

readonly class GenerateSentenceClozeQuizSession
{
    public function __construct(
        private BuildSentenceClozeQuestion $buildSentenceClozeQuestion,
    ) {}

    /**
     * Generate a sentence cloze custom quiz session by hydrating only the sampled target vocabularies.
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

        $eligibleIds = SentenceClozeQuestion::query()
            ->unlockedFor($user, $guestGroupIds)
            ->toBase()
            ->select('sentence_cloze_questions.vocabulary_id')
            ->distinct()
            ->pluck('sentence_cloze_questions.vocabulary_id');

        if ($eligibleIds->count() < $questionCount) {
            throw InsufficientQuizVocabularyException::forSentenceCloze($questionCount);
        }

        /** @var array<int, int> $targetIds */
        $targetIds = $eligibleIds
            ->shuffle()
            ->take($questionCount)
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        $vocabsById = Vocabulary::query()
            ->with(['translation', 'sentenceClozeQuestions.translation'])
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

            $cloze = $this->buildSentenceClozeQuestion->handle($target)
                ?? throw new LogicException("Missing sentence cloze question for vocabulary {$target->id}.");

            $vocabulariesById[$target->id] = VocabularyData::fromModel($target);
            $rawSteps[] = QuizStepData::quiz(
                vocabularyId: $target->id,
                quiz: $cloze,
            );
        }

        return QuizSessionData::fromSteps($vocabulariesById, $rawSteps, 'custom-quiz', count($rawSteps));
    }
}
