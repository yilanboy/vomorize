<?php

declare(strict_types=1);

use App\Actions\BuildSentenceClozeQuestion;
use App\Enums\QuizType;
use App\Models\SentenceClozeQuestion;
use App\Models\SentenceClozeQuestionTranslation;
use App\Models\Vocabulary;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Tests\TestCase;

uses(TestCase::class);

test('returns null when vocabulary has no sentence cloze question', function () {
    $vocabulary = new Vocabulary(['word' => 'ocean']);
    $vocabulary->id = 1;
    $vocabulary->setRelation('sentenceClozeQuestions', new EloquentCollection);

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
    $cloze->setRelation('translation', null);
    $vocabulary->setRelation('sentenceClozeQuestions', new EloquentCollection([$cloze]));

    $action = new BuildSentenceClozeQuestion;
    $result = $action->handle($vocabulary)?->toArray();

    expect($result)->not->toBeNull()
        ->and($result['quiz_type'])->toBe(QuizType::SentenceCloze->value)
        ->and($result['sentence_segments'])->toBe($expectedSegments)
        ->and($result)->not->toHaveKey('sentence_translation');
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
    $cloze->setRelation('translation', null);
    $vocabulary->setRelation('sentenceClozeQuestions', new EloquentCollection([$cloze]));

    $action = new BuildSentenceClozeQuestion;
    $result = $action->handle($vocabulary)?->toArray();

    expect($result)->not->toBeNull()
        ->and($result)->not->toHaveKeys(['stem', 'audio_url', 'correct_option_id'])
        ->and($result['options'])->toHaveCount(4);

    $optionIds = array_column($result['options'], 'id');
    expect(array_unique($optionIds))->toHaveCount(4)
        ->and($optionIds)->toContain(10);

    $correctOption = collect($result['options'])->firstWhere('id', 10);
    expect($correctOption)->toBe(['id' => 10, 'text' => 'built']);
});

test('includes sentence_translation when cloze question has an override translation and supports multiple questions per vocabulary', function () {
    $vocabulary = new Vocabulary(['word' => 'plant']);
    $vocabulary->id = 55;

    $cloze1 = new SentenceClozeQuestion([
        'vocabulary_id' => 55,
        'sequence' => 1,
        'sentence' => 'We grow a small {{blank}} in the garden.',
        'blank_word' => 'plant',
        'distractors' => [
            ['vocabulary_id' => 56, 'word' => 'tree'],
            ['vocabulary_id' => 57, 'word' => 'flower'],
            ['vocabulary_id' => 58, 'word' => 'grass'],
        ],
    ]);
    $cloze1->setRelation('translation', new SentenceClozeQuestionTranslation([
        'locale' => 'zh_TW',
        'translation' => '我們在花園裡種了一株小植物。',
    ]));

    $cloze2 = new SentenceClozeQuestion([
        'vocabulary_id' => 55,
        'sequence' => 2,
        'sentence' => 'Please water the {{blank}} every morning.',
        'blank_word' => 'plant',
        'distractors' => [
            ['vocabulary_id' => 56, 'word' => 'tree'],
            ['vocabulary_id' => 57, 'word' => 'flower'],
            ['vocabulary_id' => 58, 'word' => 'grass'],
        ],
    ]);
    $cloze2->setRelation('translation', new SentenceClozeQuestionTranslation([
        'locale' => 'zh_TW',
        'translation' => '請每天早上幫植物澆水。',
    ]));

    $vocabulary->setRelation('sentenceClozeQuestions', new EloquentCollection([$cloze1, $cloze2]));

    $action = new BuildSentenceClozeQuestion;
    $seenSentences = [];

    for ($i = 0; $i < 25; $i++) {
        $result = $action->handle($vocabulary)?->toArray();
        expect($result)->not->toBeNull();
        $sentence = implode('', array_map(
            static fn (array $seg): string => $seg['type'] === 'blank' ? '{{blank}}' : $seg['text'],
            $result['sentence_segments'],
        ));
        $seenSentences[$sentence] = $result['sentence_translation'] ?? null;
    }

    expect(array_keys($seenSentences))->toContain('We grow a small {{blank}} in the garden.')
        ->and($seenSentences['We grow a small {{blank}} in the garden.'])->toBe('我們在花園裡種了一株小植物。');
});
