<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\QuizQuestionData;
use App\Enums\QuizType;
use App\Models\SentenceClozeQuestion;
use App\Models\Vocabulary;

/**
 * @phpstan-import-type SentenceSegmentArray from QuizQuestionData
 * @phpstan-import-type QuizOptionArray from QuizQuestionData
 */
readonly class BuildSentenceClozeQuestion
{
    /**
     * Build sentence cloze question using curated distractors stored on the cloze record.
     */
    public function handle(Vocabulary $vocabulary, ?SentenceClozeQuestion $cloze = null): ?QuizQuestionData
    {
        if ($cloze === null) {
            $vocabulary->loadMissing('sentenceClozeQuestions.translation');
            $cloze = $vocabulary->sentenceClozeQuestions->isNotEmpty()
                ? $vocabulary->sentenceClozeQuestions->random()
                : null;
        } else {
            $cloze->loadMissing('translation');
        }

        if (! $cloze instanceof SentenceClozeQuestion) {
            return null;
        }

        /** @var array<int, QuizOptionArray> $options */
        $options = collect($cloze->distractors)
            ->filter(static fn (array $d): bool => $d['vocabulary_id'] !== $vocabulary->id)
            ->shuffle()
            ->take(QuizType::DISTRACTOR_COUNT)
            ->map(static fn (array $d): array => [
                'id' => $d['vocabulary_id'],
                'text' => $d['word'],
            ])
            ->prepend([
                'id' => $vocabulary->id,
                'text' => $cloze->blank_word,
            ])
            ->shuffle()
            ->values()
            ->all();

        $segments = $this->parseSentenceSegments($cloze->sentence, $cloze->blank_word);

        return QuizQuestionData::sentenceCloze(
            stem: $cloze->sentence,
            options: $options,
            correctOptionId: $vocabulary->id,
            sentenceSegments: $segments,
            sentenceTranslation: $cloze->translation?->translation,
        );
    }

    /**
     * @return array<int, SentenceSegmentArray>
     */
    private function parseSentenceSegments(string $sentence, string $blankWord): array
    {
        $parts = preg_split('/(\\{\\{blank\\}\\})/', $sentence, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if (! is_array($parts)) {
            return [];
        }

        /** @var array<int, SentenceSegmentArray> $segments */
        $segments = [];
        foreach ($parts as $part) {
            $segments[] = $part === '{{blank}}'
                ? ['type' => 'blank', 'text' => $blankWord]
                : ['type' => 'text', 'text' => $part];
        }

        return $segments;
    }
}
