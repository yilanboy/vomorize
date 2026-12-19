<?php

declare(strict_types=1);

use App\Actions\GenerateReviewQuizSession;
use App\Models\Group;
use App\Models\Level;
use App\Models\Vocabulary;

test('generates exactly 20 quiz steps with zero intro steps and normalized vocabularies map for a 10-vocabulary group', function () {
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    Vocabulary::factory()->count(10)->create([
        'level_id' => $level->id,
        'group_id' => $group->id,
    ]);

    $action = app(GenerateReviewQuizSession::class);
    $result = $action->handle($group)->toArray();

    expect($result)->toHaveKeys(['vocabularies', 'steps', 'correct_audio_url', 'wrong_audio_url'])
        ->and($result['vocabularies'])->toHaveCount(10)
        ->and($result['steps'])->toHaveCount(20)
        ->and(collect($result['steps'])->where('kind', 'intro'))->toHaveCount(0)
        ->and(collect($result['steps'])->where('kind', 'quiz'))->toHaveCount(20);
});

test('every vocabulary is tested twice with different question types and spaced at least 4 indices apart', function () {
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    Vocabulary::factory()->count(10)->create([
        'level_id' => $level->id,
        'group_id' => $group->id,
    ]);

    $action = app(GenerateReviewQuizSession::class);
    $result = $action->handle($group)->toArray();

    $steps = collect($result['steps'])->values();
    expect($steps)->toHaveCount(20);

    $groupedByVocab = $steps
        ->map(static fn (array $step, int $position): array => ['step' => $step, 'position' => $position])
        ->groupBy('step.vocabulary_id');
    expect($groupedByVocab)->toHaveCount(10);

    foreach ($groupedByVocab as $vocabId => $wordEntries) {
        expect($wordEntries)->toHaveCount(2);

        $first = $wordEntries[0];
        $second = $wordEntries[1];

        expect($first['step']['quiz']['quiz_type'])->not->toBe($second['step']['quiz']['quiz_type'])
            ->and(abs($second['position'] - $first['position']))->toBeGreaterThanOrEqual(4);

        foreach ($wordEntries as $entry) {
            $wq = $entry['step'];
            if ($wq['quiz']['quiz_type'] === 'audio_to_definition') {
                $otherType = $wq['quiz']['quiz_type'] === $first['step']['quiz']['quiz_type']
                    ? $second['step']['quiz']['quiz_type']
                    : $first['step']['quiz']['quiz_type'];
                expect($wq['fallback_quiz'])->not->toBeNull()
                    ->and($wq['fallback_quiz']['quiz_type'])->not->toBe('audio_to_definition')
                    ->and($wq['fallback_quiz']['quiz_type'])->not->toBe($otherType);
            } else {
                expect($wq['fallback_quiz'])->toBeNull();
            }
        }
    }
});

test('each review quiz question has 4 slim options and distractors from the same group', function () {
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    $vocabs = Vocabulary::factory()->count(10)->create([
        'level_id' => $level->id,
        'group_id' => $group->id,
    ]);
    $allVocabIds = $vocabs->pluck('id')->all();

    $action = app(GenerateReviewQuizSession::class);
    $result = $action->handle($group)->toArray();

    foreach ($result['steps'] as $quizStep) {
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
