<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\SentenceClozeQuestionData;
use App\Enums\QuizType;
use App\Models\SentenceClozeQuestion;
use App\Models\Vocabulary;

/**
 * @phpstan-import-type ClozeOptionArray from SentenceClozeQuestionData
 * @phpstan-import-type SentenceSegmentArray from SentenceClozeQuestionData
 */
readonly class BuildSentenceClozeQuestion
{
    /**
     * Build sentence cloze question using curated distractors stored on the cloze record.
     */
    public function handle(Vocabulary $vocabulary, ?SentenceClozeQuestion $cloze = null): ?SentenceClozeQuestionData
    {
        $cloze = $this->resolveCloze($vocabulary, $cloze);

        if (! $cloze instanceof SentenceClozeQuestion) {
            return null;
        }

        /** @var array<int, ClozeOptionArray> $options */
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

        return new SentenceClozeQuestionData(
            options: $options,
            sentenceSegments: $this->parseSentenceSegments($cloze->sentence, $cloze->blank_word),
            sentenceTranslation: $cloze->translation?->translation,
        );
    }

    private function resolveCloze(Vocabulary $vocabulary, ?SentenceClozeQuestion $cloze): ?SentenceClozeQuestion
    {
        if ($cloze instanceof SentenceClozeQuestion) {
            $cloze->loadMissing('translation');

            return $cloze;
        }

        $vocabulary->loadMissing('sentenceClozeQuestions.translation');

        return $vocabulary->sentenceClozeQuestions->isNotEmpty()
            ? $vocabulary->sentenceClozeQuestions->random()
            : null;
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
