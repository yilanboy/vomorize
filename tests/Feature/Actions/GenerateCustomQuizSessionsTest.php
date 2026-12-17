<?php

declare(strict_types=1);

use App\Actions\GenerateSentenceClozeQuizSession;
use App\Actions\GenerateSpellingQuizSession;
use App\Actions\SampleVocabulariesWithGroupPools;
use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\Level;
use App\Models\SentenceClozeQuestion;
use App\Models\User;
use App\Models\Vocabulary;
use Illuminate\Support\Facades\DB;

test('spelling and sentence_cloze session actions hydrate only sampled target vocabularies without loading entire pool', function (string $mode) {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $groups = Group::factory()->count(6)->create(['level_id' => $level->id]);

    foreach ($groups as $group) {
        $vocabs = Vocabulary::factory()->count(10)->create([
            'level_id' => $level->id,
            'group_id' => $group->id,
        ]);

        if ($mode === 'sentence_cloze') {
            foreach ($vocabs as $vocab) {
                SentenceClozeQuestion::factory()->create([
                    'vocabulary_id' => $vocab->id,
                ]);
            }
        }

        LearningProgress::factory()->create([
            'user_id' => $user->id,
            'level_id' => $level->id,
            'group_id' => $group->id,
            'stage' => 1,
        ]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    $session = match ($mode) {
        'spelling' => app(GenerateSpellingQuizSession::class)->handle(10, $user)->toArray(),
        'sentence_cloze' => app(GenerateSentenceClozeQuizSession::class)->handle(10, $user)->toArray(),
    };

    $queries = collect(DB::getQueryLog());
    DB::disableQueryLog();

    expect($session['steps'])->toHaveCount(10)
        ->and($session['vocabularies'])->toHaveCount(10)
        ->and($queries->count())->toBeLessThanOrEqual(5);
})->with(['spelling', 'sentence_cloze']);

test('sentence_cloze session includes override translation when present and supports multiple cloze questions per vocabulary', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    $vocabularies = Vocabulary::factory()
        ->count(10)
        ->withTranslation('zh_TW', null, '預設例句翻譯。')
        ->create([
            'level_id' => $level->id,
            'group_id' => $group->id,
        ]);

    foreach ($vocabularies as $vocab) {
        SentenceClozeQuestion::factory()
            ->withTranslation('zh_TW', '覆寫克漏字翻譯。')
            ->create([
                'vocabulary_id' => $vocab->id,
                'sequence' => 1,
            ]);

        SentenceClozeQuestion::factory()
            ->withTranslation('zh_TW', '第二題克漏字翻譯。')
            ->create([
                'vocabulary_id' => $vocab->id,
                'sequence' => 2,
            ]);
    }

    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
        'stage' => 1,
    ]);

    $session = app(GenerateSentenceClozeQuizSession::class)->handle(10, $user)->toArray();

    expect($session['steps'])->toHaveCount(10)
        ->and($session['vocabularies'])->toHaveCount(10);

    foreach ($session['steps'] as $step) {
        expect($step['quiz']['sentence_translation'])->toBeIn(['覆寫克漏字翻譯。', '第二題克漏字翻譯。']);
    }
});

test('SampleVocabulariesWithGroupPools hydrates only touched groups', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $groups = Group::factory()->count(8)->create(['level_id' => $level->id]);

    foreach ($groups as $group) {
        Vocabulary::factory()->count(10)->create([
            'level_id' => $level->id,
            'group_id' => $group->id,
        ]);

        LearningProgress::factory()->create([
            'user_id' => $user->id,
            'level_id' => $level->id,
            'group_id' => $group->id,
            'stage' => 1,
        ]);
    }

    $result = app(SampleVocabulariesWithGroupPools::class)->handle(10, $user);

    expect($result['targets'])->toHaveCount(10)
        ->and(count($result['group_pools']))->toBeLessThanOrEqual(8)
        ->and(count($result['group_pools']))->toBeGreaterThanOrEqual(1);

    foreach ($result['targets'] as $target) {
        expect($result['group_pools'])->toHaveKey($target->groupId);
    }
});
