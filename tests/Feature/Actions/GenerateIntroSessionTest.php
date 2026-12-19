<?php

declare(strict_types=1);

use App\Actions\GenerateIntroSession;
use App\Models\Group;
use App\Models\Level;
use App\Models\Vocabulary;

test('generates exactly 30 steps with 10 intros, 20 quizzes, and normalized vocabularies map for a 10-vocabulary group', function () {
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    Vocabulary::factory()->count(10)->create([
        'level_id' => $level->id,
        'group_id' => $group->id,
    ]);

    $action = app(GenerateIntroSession::class);
    $result = $action->handle($group)->toArray();

    expect($result)->toHaveKeys(['vocabularies', 'steps', 'correct_audio_url', 'wrong_audio_url'])
        ->and($result['vocabularies'])->toHaveCount(10)
        ->and($result['steps'])->toHaveCount(30)
        ->and(collect($result['steps'])->where('kind', 'intro'))->toHaveCount(10)
        ->and(collect($result['steps'])->where('kind', 'quiz'))->toHaveCount(20);
});

test('every vocabulary is introduced once in ascending id order and tested twice with different question types', function () {
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    $vocabs = Vocabulary::factory()->count(10)->create([
        'level_id' => $level->id,
        'group_id' => $group->id,
    ])->sortBy('id')->values();

    $action = app(GenerateIntroSession::class);
    $result = $action->handle($group)->toArray();

    $intros = collect($result['steps'])->where('kind', 'intro')->values();
    expect($intros)->toHaveCount(10);

    // Intros must follow vocabulary ID order
    foreach ($vocabs as $index => $vocab) {
        expect($intros[$index]['vocabulary_id'])->toBe($vocab->id);
    }

    // Quizzes: each vocabulary must be tested exactly twice, with distinct quiz types
    $quizzes = collect($result['steps'])->where('kind', 'quiz')->values();
    expect($quizzes)->toHaveCount(20);

    $groupedByVocab = $quizzes->groupBy('vocabulary_id');
    expect($groupedByVocab)->toHaveCount(10);

    foreach ($groupedByVocab as $vocabId => $wordQuizzes) {
        expect($wordQuizzes)->toHaveCount(2);

        $type1 = $wordQuizzes[0]['quiz']['quiz_type'];
        $type2 = $wordQuizzes[1]['quiz']['quiz_type'];
        expect($type1)->not->toBe($type2);

        foreach ($wordQuizzes as $wq) {
            if ($wq['quiz']['quiz_type'] === 'audio_to_definition') {
                $otherType = $wq['quiz']['quiz_type'] === $type1 ? $type2 : $type1;
                expect($wq['fallback_quiz'])->not->toBeNull()
                    ->and($wq['fallback_quiz']['quiz_type'])->not->toBe('audio_to_definition')
                    ->and($wq['fallback_quiz']['quiz_type'])->not->toBe($otherType);
            } else {
                expect($wq['fallback_quiz'])->toBeNull();
            }
        }
    }
});

test('each quiz question has 4 slim options and distractors from the same group', function () {
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    $vocabs = Vocabulary::factory()->count(10)->create([
        'level_id' => $level->id,
        'group_id' => $group->id,
    ]);
    $allVocabIds = $vocabs->pluck('id')->all();

    $action = app(GenerateIntroSession::class);
    $result = $action->handle($group)->toArray();

    $quizzes = collect($result['steps'])->where('kind', 'quiz')->values();

    foreach ($quizzes as $quizStep) {
        $quiz = $quizStep['quiz'];
        $targetId = $quizStep['vocabulary_id'];

        expect(array_keys($quiz))->toBe(['quiz_type', 'options'])
            ->and($quiz['options'])->toHaveCount(4);

        $optionIds = collect($quiz['options'])->pluck('id')->all();
        expect($optionIds)->toContain($targetId)
            ->and(count(array_unique($optionIds)))->toBe(4);

        foreach ($optionIds as $optId) {
            expect($allVocabIds)->toContain($optId);
        }

        foreach ($quiz['options'] as $option) {
            expect(array_keys($option))->toBe(['id', 'text'])
                ->and($option['text'])->not->toBeEmpty();
        }
    }
});
