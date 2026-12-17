<?php

declare(strict_types=1);

use App\Actions\BuildSpellingQuestion;
use App\Enums\QuizType;
use App\Models\Vocabulary;
use App\Models\VocabularyTranslation;
use Tests\TestCase;

uses(TestCase::class);

function makeSpellingVocabulary(string $word, int $id = 1): Vocabulary
{
    $vocabulary = new Vocabulary([
        'word' => $word,
        'part_of_speech' => 'n.',
        'pronunciation' => '/test/',
        'example_sentence' => "Example {$word}.",
    ]);
    $vocabulary->id = $id;
    $vocabulary->setRelation('translation', new VocabularyTranslation([
        'locale' => 'zh_TW',
        'definition' => '釋義',
        'example_translation' => '例句翻譯',
    ]));

    return $vocabulary;
}

test('applies ladder blank count, anchor preservation, and A-Z sorted tiles by word length', function (string $word, int $expectedBlanks, array $expectedAnchors) {
    $action = new BuildSpellingQuestion;
    $result = $action->handle(makeSpellingVocabulary($word))->toArray();

    expect($result['quiz_type'])->toBe(QuizType::Spelling->value)
        ->and($result['target_word'])->toBe(strtolower($word))
        ->and($result['stem'])->toBe('釋義');

    $slots = $result['slots'];
    $tiles = $result['tiles'];

    $blankSlots = array_filter($slots, static fn (array $slot): bool => $slot['is_blank'] === true);
    expect($blankSlots)->toHaveCount($expectedBlanks)
        ->and($tiles)->toHaveCount($expectedBlanks);

    foreach ($expectedAnchors as $anchorIndex) {
        expect($slots[$anchorIndex]['is_blank'])->toBeFalse();
    }

    $tileChars = array_column($tiles, 'char');
    $sortedChars = $tileChars;
    sort($sortedChars);
    expect($tileChars)->toBe($sortedChars);

    foreach ($tiles as $tile) {
        $slotIndex = $tile['slot_index'];
        expect($slots[$slotIndex]['is_blank'])->toBeTrue()
            ->and($slots[$slotIndex]['char'])->toBe($tile['char']);
    }
})->with([
    'length 2 (all blanked, no anchor)' => ['go', 2, []],
    'length 3 (2 blanked, first anchor kept)' => ['cat', 2, [0]],
    'length 5 (3 blanked, first anchor kept)' => ['apple', 3, [0]],
    'length 6 (4 blanked, first and last anchors kept)' => ['planet', 4, [0, 5]],
    'length 9 (5 blanked capped, first and last anchors kept)' => ['beautiful', 5, [0, 8]],
]);

test('never blanks hyphens or spaces in compound words and phrases', function (string $word, int $separatorIndex, string $separatorChar) {
    $action = new BuildSpellingQuestion;
    $result = $action->handle(makeSpellingVocabulary($word))->toArray();

    expect($result['target_word'])->toBe(strtolower($word))
        ->and($result['slots'][$separatorIndex])->toBe([
            'is_blank' => false,
            'char' => $separatorChar,
        ]);

    foreach ($result['tiles'] as $tile) {
        expect(ctype_alpha($tile['char']))->toBeTrue();
    }
})->with([
    'hyphenated' => ['Ice-Cream', 3, '-'],
    'spaced' => ['Well Known', 4, ' '],
]);
