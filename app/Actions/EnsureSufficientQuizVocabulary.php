<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\QuizMode;
use App\Exceptions\InsufficientQuizVocabularyException;
use App\Models\Group;
use App\Models\SentenceClozeQuestion;
use App\Models\User;

readonly class EnsureSufficientQuizVocabulary
{
    public function __construct(
        private ResolveAvailableQuizGroupIds $resolveAvailableQuizGroupIds,
    ) {}

    /**
     * Resolve available quiz group IDs and ensure sufficient vocabulary exists for the requested quiz.
     *
     * @param  array<int, int>  $passedGroupIds
     * @return array<int, int>
     *
     * @throws InsufficientQuizVocabularyException
     */
    public function handle(
        int $questionCount,
        QuizMode $quizMode = QuizMode::Standard,
        ?User $user = null,
        array $passedGroupIds = [],
    ): array {
        if ($questionCount <= 0) {
            throw InsufficientQuizVocabularyException::forQuestionCount($questionCount);
        }

        $availableGroupIds = $this->resolveAvailableQuizGroupIds->handle($user, $passedGroupIds);

        $totalWordsAvailable = count($availableGroupIds) * Group::VOCABULARY_PER_GROUP;
        if ($totalWordsAvailable < $questionCount) {
            throw InsufficientQuizVocabularyException::forQuestionCount($questionCount);
        }

        if ($quizMode === QuizMode::SentenceCloze) {
            $availableClozeCount = SentenceClozeQuestion::query()
                ->whereIn('group_id', $availableGroupIds)
                ->distinct()
                ->count('vocabulary_id');

            if ($availableClozeCount < $questionCount) {
                throw InsufficientQuizVocabularyException::forSentenceCloze($questionCount);
            }
        }

        return $availableGroupIds;
    }
}
