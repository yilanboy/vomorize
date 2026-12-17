<?php

declare(strict_types=1);

use App\Enums\QuizMode;
use App\Enums\QuizType;
use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\Level;
use App\Models\SentenceClozeQuestion;
use App\Models\User;
use App\Models\Vocabulary;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('guest accessing custom quiz setup page receives null counts', function () {
    $response = $this->get(route('quiz.index'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('quiz/index/Page')
        ->where('passedGroupCount', null)
        ->where('unlockedWordCount', null)
        ->where('questionCountOptions', QuizMode::QUESTION_COUNT_OPTIONS)
        ->where('defaultQuestionCount', QuizMode::DEFAULT_QUESTION_COUNT)
        ->where('availableQuizModes', QuizMode::availableValues())
        ->where('defaultQuizMode', QuizMode::defaultMode()->value));
});

test('member with no passed groups receives 0 unlocked words on setup page', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('quiz.index'));

    $response->assertOk();
    $response->assertInertia(
        fn (Assert $page) => $page
            ->component('quiz/index/Page')
            ->where('passedGroupCount', 0)
            ->where('unlockedWordCount', 0),
    );
});

test('member with passed groups receives correct unlocked word count', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $groups = Group::factory()->count(3)->create(['level_id' => $level->id]);

    // 2 groups passed stage 1, 1 group still at stage 0
    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $groups[0]->id,
        'stage' => 1,
    ]);
    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $groups[1]->id,
        'stage' => 3,
    ]);
    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $groups[2]->id,
        'stage' => 0,
    ]);

    $response = $this->actingAs($user)->get(route('quiz.index'));

    $response->assertOk();
    $response->assertInertia(
        fn (Assert $page) => $page
            ->component('quiz/index/Page')
            ->where('passedGroupCount', 2)
            ->where('unlockedWordCount', 20),
    );
});

test('get request to quiz play without session config redirects to quiz setup', function () {
    $this->get(route('quiz.play'))->assertRedirect(route('quiz.index'));
});

test('custom quiz rejects invalid question count', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('quiz.start'), [
        'question_count' => 15,
    ]);

    $response->assertSessionHasErrors('question_count');
});

test('custom quiz redirects to setup when member has insufficient unlocked words', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    Vocabulary::factory()
        ->count(10)
        ->create([
            'level_id' => $level->id,
            'group_id' => $group->id,
        ]);

    // 1 group passed = 10 words, but requests 20 questions
    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
        'stage' => 1,
    ]);

    $response = $this->actingAs($user)->post(route('quiz.start'), [
        'question_count' => 20,
    ]);

    $response->assertRedirect(route('quiz.index'));
});

test('member can start custom quiz and receives session with same-group distractors', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $groups = Group::factory()->count(2)->create(['level_id' => $level->id]);

    foreach ($groups as $group) {
        Vocabulary::factory()
            ->count(10)
            ->create([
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

    $startResponse = $this->actingAs($user)->post(route('quiz.start'), [
        'question_count' => 10,
    ]);

    $startResponse->assertRedirect(route('quiz.play'));

    $response = $this->actingAs($user)->get(route('quiz.play'));

    $response->assertOk();
    $response->assertInertia(
        fn (Assert $page) => $page
            ->component('quiz/play/Page')
            ->where('questionCount', 10)
            ->where('canDisableListening', true)
            ->has('session.steps', 10)
            ->has('session.correct_audio_url')
            ->has('session.wrong_audio_url'),
    );

    // Verify properties of steps and normalized vocabularies dictionary
    $session = $response->viewData('page')['props']['session'];
    $steps = $session['steps'];
    $vocabularies = $session['vocabularies'];
    expect($steps)->toHaveCount(10);

    $testedWordIds = [];
    foreach ($steps as $step) {
        $quiz = $step['quiz'];
        expect($quiz['options'])->toHaveCount(4);

        $targetWordId = $step['vocabulary_id'];
        expect($testedWordIds)->not->toContain($targetWordId)
            ->and($vocabularies)->toHaveKey($targetWordId);
        $testedWordIds[] = $targetWordId;
        expect($quiz['correct_option_id'])->toBe($targetWordId);

        // Verify distractors come from the same group
        $targetGroupId = $vocabularies[$targetWordId]['group_id'];
        $distractorVocabularies = Vocabulary::whereIn('id', array_column($quiz['options'], 'id'))->get();
        expect($distractorVocabularies)->toHaveCount(4);
        foreach ($distractorVocabularies as $distractor) {
            expect($distractor->group_id)->toBe($targetGroupId);
        }
    }
});

test('guest can start custom quiz by providing passed_group_ids', function () {
    $level = Level::factory()->create();
    $groups = Group::factory()->count(2)->create(['level_id' => $level->id]);

    foreach ($groups as $group) {
        Vocabulary::factory()
            ->count(10)
            ->create([
                'level_id' => $level->id,
                'group_id' => $group->id,
            ]);
    }

    $startResponse = $this->post(route('quiz.start'), [
        'question_count' => 10,
        'passed_group_ids' => $groups->pluck('id')->all(),
    ]);

    $startResponse->assertRedirect(route('quiz.play'));

    $response = $this->get(route('quiz.play'));

    $response->assertOk();
    $response->assertInertia(
        fn (Assert $page) => $page
            ->component('quiz/play/Page')
            ->where('questionCount', 10)
            ->where('canDisableListening', true)
            ->has('session.steps', 10),
    );
});

test('quiz play receives canDisableListening according to quiz mode', function (QuizMode $mode, bool $expected) {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->withVocabularies()->create(['level_id' => $level->id]);

    foreach ($group->vocabularies as $vocabulary) {
        SentenceClozeQuestion::factory()->create(['vocabulary_id' => $vocabulary->id]);
    }

    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
        'stage' => 1,
    ]);

    $this->actingAs($user)
        ->post(route('quiz.start'), [
            'question_count' => 10,
            'quiz_mode' => $mode->value,
        ])
        ->assertRedirect(route('quiz.play'));

    $this->get(route('quiz.play'))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('quiz/play/Page')
                ->where('quizMode', $mode->value)
                ->where('canDisableListening', $expected),
        );
})->with([
    'standard' => [QuizMode::Standard, true],
    'spelling' => [QuizMode::Spelling, true],
    'listening' => [QuizMode::Listening, false],
    'sentence_cloze' => [QuizMode::SentenceCloze, false],
]);

test('completing custom quiz updates daily streak for logged in user and redirects back', function () {
    $this->travelTo('2026-11-09 10:00:00');

    $user = User::factory()->create([
        'current_streak' => 0,
        'longest_streak' => 0,
        'last_studied_date' => null,
    ]);

    $response = $this
        ->actingAs($user)
        ->from(route('quiz.play'))
        ->post(route('quiz.complete'));

    $response->assertRedirect(route('quiz.play'));

    $user->refresh();
    expect($user->current_streak)
        ->toBe(1)
        ->and($user->longest_streak)
        ->toBe(1)
        ->and($user->last_studied_date?->toDateString())
        ->toBe('2026-11-09');

    // Guest completing also redirects back without errors
    $guestResponse = $this->from(route('quiz.play'))->post(route('quiz.complete'));
    $guestResponse->assertRedirect(route('quiz.play'));
});

test('completing custom quiz uses timezone cookie for midnight check-in boundary', function () {
    // 2026-10-25 16:30:00 UTC = 2026-10-26 00:30:00 Asia/Taipei
    $this->travelTo(Carbon::parse('2026-10-25 16:30:00', 'UTC'));

    $user = User::factory()->create([
        'current_streak' => 2,
        'longest_streak' => 5,
        'last_studied_date' => Carbon::parse('2026-10-25 15:00:00', 'UTC'),
    ]);

    $this->actingAs($user)
        ->withUnencryptedCookie('timezone', 'Asia/Taipei')
        ->from(route('quiz.play'))
        ->post(route('quiz.complete'))
        ->assertRedirect(route('quiz.play'));

    $user->refresh();
    expect($user->current_streak)->toBe(3)
        ->and($user->longest_streak)->toBe(5)
        ->and($user->last_studied_date?->utc()->toDateTimeString())->toBe('2026-10-25 16:30:00');
});

test('member can start custom quiz in listening mode with only audio_to_definition questions', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $groups = Group::factory()->count(2)->create(['level_id' => $level->id]);

    foreach ($groups as $group) {
        Vocabulary::factory()
            ->count(10)
            ->withTranslation('zh_TW')
            ->create([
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

    $this->actingAs($user)
        ->post(route('quiz.start'), [
            'question_count' => 10,
            'quiz_mode' => QuizMode::Listening->value,
        ])
        ->assertRedirect(route('quiz.play'));

    $response = $this->actingAs($user)->get(route('quiz.play'));

    $response->assertOk();
    $response->assertInertia(
        fn (Assert $page) => $page
            ->component('quiz/play/Page')
            ->where('questionCount', 10)
            ->where('quizMode', QuizMode::Listening->value)
            ->has('session.steps', 10),
    );

    $session = $response->viewData('page')['props']['session'];
    $steps = $session['steps'];
    $vocabularies = $session['vocabularies'];
    expect($steps)->toHaveCount(10);

    $testedWordIds = [];
    foreach ($steps as $step) {
        $quiz = $step['quiz'];
        $targetWordId = $step['vocabulary_id'];
        $targetGroupId = $vocabularies[$targetWordId]['group_id'];

        expect($testedWordIds)->not->toContain($targetWordId);
        $testedWordIds[] = $targetWordId;

        expect($quiz['quiz_type'])->toBe(QuizType::AudioToDefinition->value)
            ->and($quiz['stem'])->toBe('')
            ->and($quiz['audio_url'])->not->toBeEmpty()
            ->and($quiz['correct_option_id'])->toBe($targetWordId)
            ->and($step['fallback_quiz'])->toBeNull()
            ->and($quiz['options'])->toHaveCount(4);

        $optionVocabularies = Vocabulary::query()
            ->with('translation')
            ->whereIn('id', array_column($quiz['options'], 'id'))
            ->get()
            ->keyBy('id');

        expect($optionVocabularies)->toHaveCount(4);
        foreach ($quiz['options'] as $option) {
            $optionVocab = $optionVocabularies->get($option['id']);
            expect($optionVocab)->not->toBeNull()
                ->and($optionVocab->group_id)->toBe($targetGroupId)
                ->and($option['text'])->toBe($optionVocab->definition);
        }
    }
});

test('member can start custom quiz in spelling mode with valid slots and sorted tiles', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    Vocabulary::factory()
        ->count(10)
        ->create([
            'level_id' => $level->id,
            'group_id' => $group->id,
        ]);

    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
        'stage' => 1,
    ]);

    $startResponse = $this->actingAs($user)->post(route('quiz.start'), [
        'question_count' => 10,
        'quiz_mode' => 'spelling',
    ]);

    $startResponse->assertRedirect(route('quiz.play'));

    $response = $this->actingAs($user)->get(route('quiz.play'));

    $response->assertOk();
    $response->assertInertia(
        fn (Assert $page) => $page
            ->component('quiz/play/Page')
            ->where('questionCount', 10)
            ->where('quizMode', 'spelling')
            ->has('session.steps', 10),
    );

    $steps = $response->viewData('page')['props']['session']['steps'];
    expect($steps)->toHaveCount(10);

    foreach ($steps as $step) {
        $quiz = $step['quiz'];
        expect($quiz['quiz_type'])
            ->toBe('spelling')
            ->and($quiz)
            ->toHaveKeys(['stem', 'audio_url', 'target_word', 'slots', 'tiles'])
            ->and($step['fallback_quiz'])
            ->toBeNull();

        $slots = $quiz['slots'];
        $tiles = $quiz['tiles'];

        $blankSlots = array_filter($slots, fn (array $s): bool => $s['is_blank'] === true);

        // Tiles count must match blank slots count exactly
        expect(count($tiles))->toBe(count($blankSlots));

        // Tiles must be sorted alphabetically A-Z
        $tileChars = array_column($tiles, 'char');
        $sortedChars = $tileChars;
        sort($sortedChars);
        expect($tileChars)->toBe($sortedChars);

        // Tiles must correspond to blank slots
        foreach ($tiles as $tile) {
            $slotIndex = $tile['slot_index'];
            expect($slots[$slotIndex]['is_blank'])->toBeTrue()->and($slots[$slotIndex]['char'])->toBe($tile['char']);
        }
    }
});

test(
    'member can start custom quiz in sentence_cloze mode with inflected options and same-group distractors',
    function () {
        $user = User::factory()->create();
        $level = Level::factory()->create();
        $group = Group::factory()->create(['level_id' => $level->id]);

        $vocabularies = Vocabulary::factory()
            ->count(10)
            ->create([
                'level_id' => $level->id,
                'group_id' => $group->id,
            ]);

        foreach ($vocabularies as $index => $vocab) {
            $peerIds = $vocabularies
                ->filter(fn (Vocabulary $v): bool => $v->id !== $vocab->id)
                ->take(4)
                ->values();

            SentenceClozeQuestion::factory()->create([
                'vocabulary_id' => $vocab->id,
                'sentence' => "She {{blank}} the answer for item {$index}.",
                'blank_word' => $vocab->word.'ed',
                'distractors' => $peerIds->map(fn (Vocabulary $peer): array => [
                    'vocabulary_id' => $peer->id,
                    'word' => $peer->word.'ed',
                ])->all(),
            ]);
        }

        LearningProgress::factory()->create([
            'user_id' => $user->id,
            'level_id' => $level->id,
            'group_id' => $group->id,
            'stage' => 1,
        ]);

        $startResponse = $this->actingAs($user)->post(route('quiz.start'), [
            'question_count' => 10,
            'quiz_mode' => 'sentence_cloze',
        ]);

        $startResponse->assertRedirect(route('quiz.play'));

        $response = $this->actingAs($user)->get(route('quiz.play'));

        $response->assertOk();
        $response->assertInertia(
            fn (Assert $page) => $page
                ->component('quiz/play/Page')
                ->where('questionCount', 10)
                ->where('quizMode', 'sentence_cloze')
                ->has('session.steps', 10),
        );

        $session = $response->viewData('page')['props']['session'];
        $steps = $session['steps'];
        $sessionVocabularies = $session['vocabularies'];
        expect($steps)->toHaveCount(10);

        $vocabById = $vocabularies->keyBy('id');

        foreach ($steps as $step) {
            $quiz = $step['quiz'];
            $targetVocab = $sessionVocabularies[$step['vocabulary_id']];

            expect($quiz['quiz_type'])
                ->toBe('sentence_cloze')
                ->and($quiz['correct_option_id'])
                ->toBe($targetVocab['id'])
                ->and($quiz['audio_url'])
                ->toBe('')
                ->and($quiz)
                ->not->toHaveKey('sentence_translation')->and($targetVocab['example_translation'])
                ->not->toBeEmpty()->and($quiz['options'])->toHaveCount(4)->and($step['fallback_quiz'])->toBeNull();

            $blankSegments = array_values(
                array_filter(
                    $quiz['sentence_segments'],
                    fn (array $segment): bool => $segment['type'] === 'blank',
                ),
            );

            expect($blankSegments)
                ->toHaveCount(1)
                ->and($blankSegments[0]['text'])
                ->toBe($targetVocab['word'].'ed');

            foreach ($quiz['options'] as $option) {
                $expectedVocab = $vocabById->get($option['id']);
                expect($expectedVocab)
                    ->not
                    ->toBeNull()
                    ->and($option['text'])
                    ->toBe($expectedVocab->word.'ed');
            }
        }
    },
);

test('custom quiz start redirects to setup when sentence_cloze questions are missing for the requested count', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    Vocabulary::factory()
        ->count(10)
        ->create([
            'level_id' => $level->id,
            'group_id' => $group->id,
        ]);

    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
        'stage' => 1,
    ]);

    $this->actingAs($user)
        ->post(route('quiz.start'), [
            'question_count' => 10,
            'quiz_mode' => QuizMode::SentenceCloze->value,
        ])
        ->assertRedirect(route('quiz.index'));
});

test('custom quiz returns 422 json when vocabulary is insufficient for json request', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson(route('quiz.start'), [
            'question_count' => 10,
        ])
        ->assertUnprocessable()
        ->assertJsonStructure(['message']);
});

test('custom quiz generates exact step count for each supported question count option', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $groups = Group::factory()->count(10)->create(['level_id' => $level->id]);

    foreach ($groups as $group) {
        Vocabulary::factory()
            ->count(Group::VOCABULARY_PER_GROUP)
            ->create([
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

    $groupIds = $groups->pluck('id')->toArray();

    foreach (QuizMode::QUESTION_COUNT_OPTIONS as $count) {
        $this
            ->actingAs($user)
            ->session([
                'custom_quiz_config' => [
                    'question_count' => $count,
                    'quiz_mode' => QuizMode::defaultMode()->value,
                    'passed_group_ids' => $groupIds,
                ],
            ])
            ->get(route('quiz.play'))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('quiz/play/Page')
                    ->where('questionCount', $count)
                    ->has('session.steps', $count),
            );
    }
});

test('guest starting custom quiz without passed_group_ids fails validation', function () {
    $this->post(route('quiz.start'), [
        'question_count' => 10,
    ])->assertSessionHasErrors('passed_group_ids');
});

test('custom quiz rejects invalid quiz mode', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('quiz.start'), [
            'question_count' => 10,
            'quiz_mode' => 'invalid_mode',
        ])
        ->assertSessionHasErrors('quiz_mode');
});

test('custom quiz rejects non-existent group ids in passed_group_ids', function () {
    $this->post(route('quiz.start'), [
        'question_count' => 10,
        'passed_group_ids' => [999999],
    ])->assertSessionHasErrors('passed_group_ids.0');
});

test('guest with insufficient passed_group_ids is redirected to quiz setup', function () {
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    $this->post(route('quiz.start'), [
        'question_count' => 20,
        'passed_group_ids' => [$group->id],
    ])->assertRedirect(route('quiz.index'));
});

test('authenticated member cannot unlock custom quiz by passing unpassed group ids', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);
    Vocabulary::factory()->count(10)->create([
        'level_id' => $level->id,
        'group_id' => $group->id,
    ]);

    $this->actingAs($user)
        ->post(route('quiz.start'), [
            'question_count' => 10,
            'passed_group_ids' => [$group->id],
        ])
        ->assertRedirect(route('quiz.index'));
});

test('quiz play redirects to setup when session config exceeds currently available words', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    $this->actingAs($user)
        ->session([
            'custom_quiz_config' => [
                'question_count' => 10,
                'quiz_mode' => QuizMode::Standard->value,
                'passed_group_ids' => [$group->id],
            ],
        ])
        ->get(route('quiz.play'))
        ->assertRedirect(route('quiz.index'));
});

test('quiz play redirects to setup when sentence_cloze questions are missing for requested count', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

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

    $this->actingAs($user)
        ->session([
            'custom_quiz_config' => [
                'question_count' => 10,
                'quiz_mode' => QuizMode::SentenceCloze->value,
                'passed_group_ids' => [$group->id],
            ],
        ])
        ->get(route('quiz.play'))
        ->assertRedirect(route('quiz.index'));
});

test('guest custom quiz validation verifies multiple passed_group_ids in a single groups query', function () {
    $level = Level::factory()->create();
    $groups = Group::factory()->count(5)->create(['level_id' => $level->id]);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->post(route('quiz.start'), [
        'question_count' => 10,
        'passed_group_ids' => $groups->pluck('id')->all(),
    ])->assertRedirect(route('quiz.play'));

    $groupTableQueries = collect(DB::getQueryLog())
        ->filter(fn (array $entry): bool => str_contains($entry['query'], '"groups"') || str_contains($entry['query'], '`groups`'))
        ->count();

    DB::disableQueryLog();

    expect($groupTableQueries)->toBeLessThanOrEqual(2);
});
