<?php

declare(strict_types=1);

use App\Actions\BuildSentenceClozeQuestion;
use App\Enums\QuizType;
use App\Models\SentenceClozeQuestion;
use App\Models\Vocabulary;
use Tests\TestCase;

uses(TestCase::class);

test('returns null when vocabulary has no sentence cloze question', function () {
    $vocabulary = new Vocabulary(['word' => 'ocean']);
    $vocabulary->id = 1;
    $vocabulary->setRelation('sentenceClozeQuestion', null);

    $action = new BuildSentenceClozeQuestion;

    expect($action->handle($vocabulary))->toBeNull();
});

test('parses blank placeholder at start, middle, and end of sentence', function (string $sentence, string $blankWord, array $expectedSegments) {
    $vocabulary = new Vocabulary(['word' => $blankWord]);
    $vocabulary->id = 1;

    $cloze = new SentenceClozeQuestion([
        'vocabulary_id' => 1,
        'sentence' => $sentence,
        'blank_word' => $blankWord,
        'distractors' => [
            ['vocabulary_id' => 2, 'word' => 'alpha'],
            ['vocabulary_id' => 3, 'word' => 'beta'],
            ['vocabulary_id' => 4, 'word' => 'gamma'],
        ],
    ]);
    $vocabulary->setRelation('sentenceClozeQuestion', $cloze);

    $action = new BuildSentenceClozeQuestion;
    $result = $action->handle($vocabulary);

    expect($result)->not->toBeNull()
        ->and($result['quiz_type'])->toBe(QuizType::SentenceCloze->value)
        ->and($result['sentence_segments'])->toBe($expectedSegments);
})->with([
    'start' => [
        '{{blank}} is essential.',
        'water',
        [
            ['type' => 'blank', 'text' => 'water'],
            ['type' => 'text', 'text' => ' is essential.'],
        ],
    ],
    'middle' => [
        'She {{blank}} quickly.',
        'ran',
        [
            ['type' => 'text', 'text' => 'She '],
            ['type' => 'blank', 'text' => 'ran'],
            ['type' => 'text', 'text' => ' quickly.'],
        ],
    ],
    'end' => [
        'They chose {{blank}}',
        'peace',
        [
            ['type' => 'text', 'text' => 'They chose '],
            ['type' => 'blank', 'text' => 'peace'],
        ],
    ],
]);

test('filters out self id from distractors and returns 4 unique options including correct answer', function () {
    $vocabulary = new Vocabulary(['word' => 'build']);
    $vocabulary->id = 10;

    $cloze = new SentenceClozeQuestion([
        'vocabulary_id' => 10,
        'sentence' => 'They {{blank}} a bridge.',
        'blank_word' => 'built',
        'distractors' => [
            ['vocabulary_id' => 10, 'word' => 'built'],
            ['vocabulary_id' => 11, 'word' => 'broke'],
            ['vocabulary_id' => 12, 'word' => 'drove'],
            ['vocabulary_id' => 13, 'word' => 'wrote'],
        ],
    ]);
    $vocabulary->setRelation('sentenceClozeQuestion', $cloze);

    $action = new BuildSentenceClozeQuestion;
    $result = $action->handle($vocabulary);

    expect($result)->not->toBeNull()
        ->and($result['correct_option_id'])->toBe(10)
        ->and($result['options'])->toHaveCount(4);

    $optionIds = array_column($result['options'], 'id');
    expect(array_unique($optionIds))->toHaveCount(4)
        ->and($optionIds)->toContain(10);

    $correctOption = collect($result['options'])->firstWhere('id', 10);
    expect($correctOption)->toBe(['id' => 10, 'text' => 'built']);
});
