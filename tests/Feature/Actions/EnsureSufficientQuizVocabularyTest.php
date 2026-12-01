<?php

declare(strict_types=1);

use App\Actions\EnsureSufficientQuizVocabulary;
use App\Enums\QuizMode;
use App\Exceptions\InsufficientQuizVocabularyException;
use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\Level;
use App\Models\SentenceClozeQuestion;
use App\Models\User;
use App\Models\Vocabulary;

it('returns eligible group ids when member has sufficient unlocked vocabulary', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $groups = Group::factory()->count(2)->create(['level_id' => $level->id]);

    foreach ($groups as $group) {
        LearningProgress::factory()->create([
            'user_id' => $user->id,
            'level_id' => $level->id,
            'group_id' => $group->id,
            'stage' => 1,
        ]);
    }

    $resolved = app(EnsureSufficientQuizVocabulary::class)->handle(20, QuizMode::Standard, $user);

    expect($resolved)->toEqualCanonicalizing($groups->pluck('id')->all());
});

it('throws when requested question count is zero or negative', function () {
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    app(EnsureSufficientQuizVocabulary::class)->handle(0, QuizMode::Standard, null, [$group->id]);
})->throws(InsufficientQuizVocabularyException::class);

it('throws when unlocked vocabulary pool is smaller than requested question count', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
        'stage' => 1,
    ]);

    app(EnsureSufficientQuizVocabulary::class)->handle(20, QuizMode::Standard, $user);
})->throws(InsufficientQuizVocabularyException::class);

it('throws in sentence_cloze mode when eligible cloze questions are fewer than requested count', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    $vocabularies = Vocabulary::factory()
        ->count(10)
        ->create([
            'level_id' => $level->id,
            'group_id' => $group->id,
        ]);

    SentenceClozeQuestion::factory()->create([
        'vocabulary_id' => $vocabularies->first()->id,
    ]);

    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
        'stage' => 1,
    ]);

    app(EnsureSufficientQuizVocabulary::class)->handle(10, QuizMode::SentenceCloze, $user);
})->throws(InsufficientQuizVocabularyException::class);

it('returns eligible group ids in sentence_cloze mode when sufficient cloze questions exist', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    $vocabularies = Vocabulary::factory()
        ->count(10)
        ->create([
            'level_id' => $level->id,
            'group_id' => $group->id,
        ]);

    foreach ($vocabularies as $vocabulary) {
        SentenceClozeQuestion::factory()->create([
            'vocabulary_id' => $vocabulary->id,
        ]);
    }

    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
        'stage' => 1,
    ]);

    $resolved = app(EnsureSufficientQuizVocabulary::class)->handle(10, QuizMode::SentenceCloze, $user);

    expect($resolved)->toBe([$group->id]);
});
