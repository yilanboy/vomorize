<?php

declare(strict_types=1);

use App\Actions\BuildSpellingQuestion;
use App\Enums\QuizType;

test('applies ladder blank count, anchor preservation, and contiguous bounds by word length', function (
    string $word,
    int $expectedBlanks,
    int $minStart,
    int $maxEndExclusive,
) {
    $action = new BuildSpellingQuestion;
    $chars = mb_str_split(mb_strtolower($word, 'UTF-8'), 1, 'UTF-8');

    for ($i = 0; $i < 20; $i++) {
        $result = $action->handle($word)->toArray();

        expect($result['quiz_type'])->toBe(QuizType::Spelling->value)
            ->and($result['blank_length'])->toBe($expectedBlanks)
            ->and($result['blank_start'])->toBeGreaterThanOrEqual($minStart)
            ->and($result['blank_start'] + $result['blank_length'])->toBeLessThanOrEqual($maxEndExclusive);

        for ($offset = 0; $offset < $result['blank_length']; $offset++) {
            expect(ctype_alpha($chars[$result['blank_start'] + $offset]))->toBeTrue();
        }
    }
})->with([
    'length 1 (all blanked, no anchor)' => ['I', 1, 0, 1],
    'length 2 (all blanked, no anchor)' => ['go', 2, 0, 2],
    'length 3 (2 blanked, first anchor kept)' => ['cat', 2, 1, 3],
    'length 4 (3 blanked, first anchor kept)' => ['book', 3, 1, 4],
    'length 5 (3 blanked, first anchor kept)' => ['apple', 3, 1, 5],
    'length 6 (4 blanked, first and last anchors kept)' => ['planet', 4, 1, 5],
    'length 7 (4 blanked, first and last anchors kept)' => ['picture', 4, 1, 6],
    'length 8 (4 blanked, first and last anchors kept)' => ['computer', 4, 1, 7],
    'length 9 (5 blanked capped, first and last anchors kept)' => ['beautiful', 5, 1, 8],
]);

test('keeps blanks strictly contiguous within one alphabetic segment without crossing separators or accents', function (
    string $word,
    int $expectedBlanks,
) {
    $action = new BuildSpellingQuestion;
    $chars = mb_str_split(mb_strtolower($word, 'UTF-8'), 1, 'UTF-8');

    for ($i = 0; $i < 20; $i++) {
        $result = $action->handle($word)->toArray();

        expect($result['blank_length'])->toBe($expectedBlanks)
            ->and($result['blank_start'])->toBeGreaterThanOrEqual(0)
            ->and($result['blank_start'] + $result['blank_length'])->toBeLessThanOrEqual(count($chars));

        for ($offset = 0; $offset < $result['blank_length']; $offset++) {
            expect(ctype_alpha($chars[$result['blank_start'] + $offset]))->toBeTrue();
        }
    }
})->with([
    'hyphenated capped to longest run (Ice-Cream)' => ['Ice-Cream', 4],
    'spaced capped to longest run (Well Known)' => ['Well Known', 4],
    'hyphenated full K inside first run (check-in)' => ['check-in', 4],
    'multi-hyphen capped to longest run (tug-of-war)' => ['tug-of-war', 2],
    'apostrophe (o\'clock)' => ["o'clock", 4],
    'abbreviated with periods (a.m.)' => ['a.m.', 1],
    'accented word (fiancé)' => ['fiancé', 3],
]);

test('returns zero-length blank range when word has no alphabetic characters', function () {
    $result = (new BuildSpellingQuestion)->handle('---')->toArray();

    expect($result)->toBe([
        'quiz_type' => QuizType::Spelling->value,
        'blank_start' => 0,
        'blank_length' => 0,
    ]);
});
