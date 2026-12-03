<?php

declare(strict_types=1);

use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\Level;
use App\Models\SentenceClozeQuestion;
use App\Models\User;
use App\Models\Vocabulary;
use Tests\Browser\Concerns\InteractsWithGuestProgress;
use Tests\Browser\Concerns\PlaysCustomQuizzes;

uses(
    InteractsWithGuestProgress::class,
    PlaysCustomQuizzes::class,
);

test('guest sees empty state on custom quiz page and navigates via cta and header link', function () {
    visit('/quiz')
        ->assertNoSmoke()
        ->assertSee('自訂測驗')
        ->assertSee('尚未解鎖自訂測驗')
        ->click('前往單字等級開始學習')
        ->assertPathIs('/levels')
        ->assertNoSmoke()
        ->click('header a:text-is("自訂測驗")')
        ->assertPathIs('/quiz')
        ->assertNoSmoke();
});

test('member completes standard custom quiz with perfect score and sees 100/100 result', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->withVocabularies()->create(['level_id' => $level->id]);

    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
        'stage' => 1,
    ]);

    loginAsUser($user);

    $page = visit(route('quiz.index'));

    $page
        ->assertNoSmoke()
        ->click('@count-option-10')
        ->click('@start-quiz-button')
        ->assertPathIs('/quiz/play')
        ->assertSee('1 / 10');

    $this->playCustomQuiz($page, 10);

    $page
        ->assertSee('自訂測驗完成！')
        ->assertSee('100 / 100')
        ->assertDontSee('All Inertia requests must receive a valid Inertia response')
        ->assertNoSmoke();
});

test('member completes listening custom quiz with only audio questions and hidden disable-listening button', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->withVocabularies()->create(['level_id' => $level->id]);

    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
        'stage' => 1,
    ]);

    loginAsUser($user);

    $page = visit(route('quiz.index'));

    $page
        ->assertNoSmoke()
        ->click('@count-option-10')
        ->click('@mode-option-listening')
        ->assertAriaAttribute('@mode-option-listening', 'pressed', 'true')
        ->click('@start-quiz-button')
        ->assertPathIs('/quiz/play')
        ->assertSee('1 / 10')
        ->assertSee('聽發音選釋義')
        ->assertMissing('@disable-listening-button');

    $this->playCustomQuiz($page, 10);

    $page
        ->assertSee('100 / 100')
        ->assertNoSmoke();
});

it("can remember user's choices", function () {
    app()->setLocale('zh_TW');

    $user = loginAsUser();

    $level = Level::factory()->create();
    $groups = Group::factory()
        ->count(2)
        ->create([
            'level_id' => $level->id,
        ]);
    $user->learningProgress()->createMany([
        [
            'level_id' => $level->id,
            'group_id' => $groups[0]->id,
            'stage' => 1,
            'last_score' => 90,
            'last_reviewed_at' => now()->subDay(),
            'next_review_at' => now()->subDay(),
        ],
        [
            'level_id' => $level->id,
            'group_id' => $groups[1]->id,
            'stage' => 1,
            'last_score' => 90,
            'last_reviewed_at' => now()->subDay(),
            'next_review_at' => now()->subDay(),
        ],
    ]);

    $page = visit('/quiz');
    $page
        ->assertNoSmoke()
        ->assertDontSee('尚未解鎖自訂測驗')
        ->assertSee('選擇測驗題數')
        ->assertSee('測驗題型模式')
        ->assertAriaAttribute('@count-option-10', 'pressed', 'true')
        ->assertAriaAttribute('@count-option-20', 'pressed', 'false')
        ->assertAriaAttribute('@mode-option-standard', 'pressed', 'true')
        ->assertAriaAttribute('@mode-option-spelling', 'pressed', 'false')
        ->click('@count-option-20')
        ->click('@mode-option-spelling')
        ->assertAriaAttribute('@count-option-20', 'pressed', 'true')
        ->assertAriaAttribute('@mode-option-spelling', 'pressed', 'true')
        ->click('a:has-text("單字等級")')
        ->assertPathIs('/levels')
        ->assertNoSmoke()
        ->click('a:has-text("自訂測驗")')
        ->assertPathIs('/quiz')
        ->assertNoSmoke()
        ->assertAriaAttribute('@count-option-20', 'pressed', 'true')
        ->assertAriaAttribute('@mode-option-spelling', 'pressed', 'true');
});

it('falls back to 10 questions when switching to a user with only 10 unlocked words', function () {
    app()->setLocale('zh_TW');
    SentenceClozeQuestion::factory()->create();

    $level = Level::factory()->create();
    $groups = Group::factory()
        ->count(2)
        ->create([
            'level_id' => $level->id,
        ]);

    $userWith20Words = User::factory()->create([
        'name' => 'Twenty User',
    ]);
    $userWith20Words
        ->learningProgress()
        ->createMany([
            [
                'level_id' => $level->id,
                'group_id' => $groups[0]->id,
                'stage' => 1,
                'last_score' => 90,
                'last_reviewed_at' => now()->subDay(),
                'next_review_at' => now()->subDay(),
            ],
            [
                'level_id' => $level->id,
                'group_id' => $groups[1]->id,
                'stage' => 1,
                'last_score' => 90,
                'last_reviewed_at' => now()->subDay(),
                'next_review_at' => now()->subDay(),
            ],
        ]);

    $userWith10Words = User::factory()->create([
        'name' => 'Ten User',
    ]);
    $userWith10Words
        ->learningProgress()
        ->create([
            'level_id' => $level->id,
            'group_id' => $groups[0]->id,
            'stage' => 1,
            'last_score' => 90,
            'last_reviewed_at' => now()->subDay(),
            'next_review_at' => now()->subDay(),
        ]);

    loginAsUser($userWith20Words);

    $page = visit('/quiz');
    $page
        ->assertNoSmoke()
        ->assertSee('20 個單字')
        ->click('@count-option-20')
        ->assertAriaAttribute('@count-option-20', 'pressed', 'true')
        ->click('header button:has-text("TU")')
        ->click('@logout-button')
        ->assertPathIs('/')
        ->click('header a:has-text("登入")')
        ->assertPathIs('/login')
        ->fill('#email', $userWith10Words->email)
        ->fill('#password', 'password')
        ->click('@login-button')
        ->assertPathIs('/dashboard')
        ->click('header a:has-text("自訂測驗")')
        ->assertPathIs('/quiz')
        ->assertNoSmoke()
        ->assertSee('10 個單字')
        ->assertAriaAttribute('@count-option-10', 'pressed', 'true')
        ->assertAriaAttribute('@count-option-20', 'pressed', 'false');
});

it('falls back to backend defaults when stored preferences are outside allowed ranges', function () {
    app()->setLocale('zh_TW');

    $user = loginAsUser();
    $level = Level::factory()->create();
    $group = Group::factory()->create([
        'level_id' => $level->id,
    ]);
    $user->learningProgress()->create([
        'level_id' => $level->id,
        'group_id' => $group->id,
        'stage' => 1,
        'last_score' => 90,
        'last_reviewed_at' => now()->subDay(),
        'next_review_at' => now()->subDay(),
    ]);

    $page = visit('/quiz');
    $page->script(
        <<<'JS'
                localStorage.setItem('quiz_question_count', '999');
                localStorage.setItem('quiz_mode', 'unsupported_mode');
            JS,
    );

    $page
        ->navigate('/quiz')
        ->assertNoSmoke()
        ->assertAriaAttribute('@count-option-10', 'pressed', 'true')
        ->assertAriaAttribute('@mode-option-standard', 'pressed', 'true')
        ->assertAriaAttribute('@mode-option-listening', 'pressed', 'false')
        ->assertAriaAttribute('@mode-option-sentence-cloze', 'pressed', 'false')
        ->assertAriaAttribute('@mode-option-spelling', 'pressed', 'false');
});

test('member completes sentence cloze custom quiz with post-answer translation reveal and sees 100/100 result', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    $vocabularies = Vocabulary::factory()
        ->count(10)
        ->withTranslation('zh_TW', null, '團隊執行了這項計畫。')
        ->create([
            'level_id' => $level->id,
            'group_id' => $group->id,
        ]);

    foreach ($vocabularies as $index => $vocab) {
        $peers = $vocabularies
            ->filter(fn (Vocabulary $v): bool => $v->id !== $vocab->id)
            ->take(4)
            ->values();

        SentenceClozeQuestion::factory()->create([
            'vocabulary_id' => $vocab->id,
            'sentence' => "The team {{blank}} the plan for task {$index}.",
            'blank_word' => $vocab->word.'ed',
            'distractors' => $peers->map(fn (Vocabulary $peer): array => [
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

    loginAsUser($user);

    $page = visit(route('quiz.index'));

    $page
        ->assertNoSmoke()
        ->click('@count-option-10')
        ->click('@mode-option-sentence-cloze')
        ->assertAriaAttribute('@mode-option-sentence-cloze', 'pressed', 'true')
        ->click('@start-quiz-button')
        ->assertPathIs('/quiz/play')
        ->assertSee('1 / 10')
        ->assertSee('看例句選字')
        ->assertSee('_____')
        ->assertMissing('@disable-listening-button')
        ->assertAttribute('[data-test="sentence-cloze-reveal"]', 'aria-hidden', 'true')
        ->assertSeeIn('@current-step', '1')
        ->assertDisabled('@continue-button')
        ->assertEnabled('@correct-option')
        ->click('@correct-option')
        ->assertAttribute('[data-test="sentence-cloze-reveal"]', 'aria-hidden', 'false')
        ->assertSee('團隊執行了這項計畫。')
        ->assertEnabled('@continue-button')
        ->click('@continue-button');

    for ($count = 2; $count <= 10; $count++) {
        $page
            ->assertSeeIn('@current-step', (string) $count)
            ->assertDisabled('@continue-button')
            ->assertEnabled('@correct-option')
            ->click('@correct-option')
            ->assertEnabled('@continue-button')
            ->click('@continue-button');
    }

    $page
        ->assertSee('100 / 100')
        ->assertNoSmoke();
});

test('member completes spelling custom quiz with perfect score and sees 100/100 result', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
        'stage' => 1,
    ]);

    Vocabulary::factory()
        ->count(10)
        ->create([
            'level_id' => $level->id,
            'group_id' => $group->id,
        ]);

    loginAsUser($user);

    $page = visit(route('quiz.index'));

    $page
        ->assertNoSmoke()
        ->click('@count-option-10')
        ->click('@mode-option-spelling')
        ->assertAriaAttribute('@mode-option-spelling', 'pressed', 'true')
        ->click('@start-quiz-button')
        ->assertPathIs('/quiz/play')
        ->assertSee('1 / 10')
        ->assertSee('拼音測驗')
        ->assertSee('退格')
        ->assertSee('清除');

    $this->playSpellingQuiz($page, 10);

    $page
        ->assertSee('100 / 100')
        ->assertNoSmoke();
});

test('custom quiz result summary matches partial correct count and lists wrong answers', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->withVocabularies()->create(['level_id' => $level->id]);

    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
        'stage' => 1,
    ]);

    loginAsUser($user);

    $page = visit(route('quiz.index'));

    $page
        ->assertNoSmoke()
        ->click('@count-option-10')
        ->click('@start-quiz-button')
        ->assertPathIs('/quiz/play')
        ->assertSee('1 / 10');

    $this->playCustomQuiz($page, 10, 3);

    $page->assertSee('70 / 100');
});

test('guest with passed group in indexeddb unlocks and completes custom quiz', function () {
    $level = Level::factory()->create();
    $group = Group::factory()->withVocabularies()->create(['level_id' => $level->id]);
    SentenceClozeQuestion::factory()->create();

    $page = visit('/');
    $this->seedGuestProgress($page, [
        $this->guestProgressRecord($group, stage: 1),
    ]);

    $page->navigate(route('quiz.index'))
        ->assertNoSmoke()
        ->assertSee('10 個單字')
        ->click('@count-option-10')
        ->click('@start-quiz-button')
        ->assertPathIs('/quiz/play')
        ->assertSee('1 / 10');

    $this->playCustomQuiz($page, 10);

    $page
        ->assertSee('100 / 100')
        ->assertNoSmoke();
});

test('spelling custom quiz supports backspace, clear, and wrong answer feedback', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    $words = ['planet', 'market', 'silver', 'garden', 'castle', 'forest', 'bridge', 'candle', 'danger', 'author'];
    foreach ($words as $word) {
        Vocabulary::factory()->create([
            'level_id' => $level->id,
            'group_id' => $group->id,
            'word' => $word,
        ]);
    }

    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
        'stage' => 1,
    ]);

    loginAsUser($user);

    $page = visit(route('quiz.index'));

    $page
        ->assertNoSmoke()
        ->click('@count-option-10')
        ->click('@mode-option-spelling')
        ->click('@start-quiz-button')
        ->assertPathIs('/quiz/play')
        ->assertSeeIn('@current-step', '1')
        ->assertDisabled('button:has-text("退格")')
        ->assertDisabled('button:has-text("清除")')
        ->click('@tile-1')
        ->assertDisabled('@tile-1')
        ->assertEnabled('button:has-text("退格")')
        ->assertEnabled('button:has-text("清除")')
        ->click('button:has-text("退格")')
        ->assertEnabled('@tile-1')
        ->assertDisabled('button:has-text("退格")')
        ->click('@tile-1')
        ->click('@tile-2')
        ->click('button:has-text("清除")')
        ->assertEnabled('@tile-1')
        ->assertEnabled('@tile-2')
        ->assertDisabled('button:has-text("清除")')
        ->click('@tile-4')
        ->click('@tile-3')
        ->click('@tile-2')
        ->click('@tile-1')
        ->assertSee(__('ui.quiz.spelling.correct_answer'))
        ->assertEnabled('@continue-button')
        ->click('@continue-button');

    $this->playSpellingQuiz($page, 10, startStep: 2);

    $page
        ->assertSee('90 / 100')
        ->assertSee('本次錯誤單字回顧')
        ->assertNoSmoke();
});
