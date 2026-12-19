<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\SpellingQuestionData;

readonly class BuildSpellingQuestion
{
    /**
     * Build spelling question with a single contiguous blank range preserving anchors.
     */
    public function handle(string $word): SpellingQuestionData
    {
        $chars = mb_str_split(mb_strtolower($word, 'UTF-8'), 1, 'UTF-8');
        $alphaIndices = array_keys(array_filter($chars, static fn (string $char): bool => ctype_alpha($char)));

        if ($alphaIndices === []) {
            return new SpellingQuestionData(blankStart: 0, blankLength: 0);
        }

        $candidateIndices = $this->candidateIndices($alphaIndices);
        $runs = $this->groupContiguousRuns($candidateIndices);

        if ($runs === []) {
            return new SpellingQuestionData(blankStart: 0, blankLength: 0);
        }

        $maxRunLength = max(array_map(count(...), $runs));
        $blankLength = min($this->targetBlankCount(count($alphaIndices)), $maxRunLength);

        $startOffsets = [];
        foreach ($runs as $run) {
            $limit = count($run) - $blankLength;
            for ($offset = 0; $offset <= $limit; $offset++) {
                $startOffsets[] = $run[$offset];
            }
        }

        if ($startOffsets === []) {
            return new SpellingQuestionData(blankStart: 0, blankLength: 0);
        }

        return new SpellingQuestionData(
            blankStart: $startOffsets[random_int(0, count($startOffsets) - 1)],
            blankLength: $blankLength,
        );
    }

    /**
     * Determine target blank count K based on alphabetic character count.
     */
    private function targetBlankCount(int $alphaCount): int
    {
        return match (true) {
            $alphaCount <= 2 => $alphaCount,
            $alphaCount === 3 => 2,
            $alphaCount <= 5 => 3,
            $alphaCount <= 8 => 4,
            default => 5,
        };
    }

    /**
     * Exclude anchor letters: keep first for 3-5 letters, keep first & last for >= 6 letters.
     *
     * @param  array<int, int>  $alphaIndices
     * @return array<int, int>
     */
    private function candidateIndices(array $alphaIndices): array
    {
        $alphaCount = count($alphaIndices);

        if ($alphaCount <= 2) {
            return $alphaIndices;
        }

        if ($alphaCount <= 5) {
            return array_slice($alphaIndices, 1);
        }

        return array_slice($alphaIndices, 1, -1);
    }

    /**
     * Group sorted character indices into maximal contiguous runs without crossing separators.
     *
     * @param  array<int, int>  $indices
     * @return list<non-empty-list<int>>
     */
    private function groupContiguousRuns(array $indices): array
    {
        $runs = [];
        $currentRun = [];

        foreach ($indices as $index) {
            if ($currentRun === [] || $index === $currentRun[array_key_last($currentRun)] + 1) {
                $currentRun[] = $index;

                continue;
            }

            $runs[] = $currentRun;
            $currentRun = [$index];
        }

        if ($currentRun !== []) {
            $runs[] = $currentRun;
        }

        return $runs;
    }
}
