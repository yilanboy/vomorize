<?php

declare(strict_types=1);

use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\Level;
use App\Models\SentenceClozeQuestion;
use App\Models\User;
use Tests\Browser\Concerns\InteractsWithGuestProgress;

uses(InteractsWithGuestProgress::class);

test('public pages load without javascript errors', function (string $url) {
    SentenceClozeQuestion::factory()->create();

    visit($url)
        ->assertNoSmoke();
})->with([
    'home' => '/',
    'levels' => '/levels',
    'login' => '/login',
    'register' => '/register',
    'forgot password' => '/forgot-password',
]);

test('level detail page loads without javascript errors', function () {
    $level = Level::factory()
        ->withTranslation('zh_TW', '基礎入門')
        ->create();

    visit("/levels/{$level->id}")
        ->assertSee('基礎入門')
        ->assertNoSmoke();
});

test('guest header displays navigation links and navigates to home via logo and home link', function () {
    SentenceClozeQuestion::factory()->create();

    visit('/levels')
        ->assertSee('首頁')
        ->assertSee('單字等級')
        ->assertSee('自訂測驗')
        ->assertNoSmoke()
        ->click('header span:text-is("Vomorize")')
        ->assertPathIs('/')
        ->assertNoSmoke()
        ->navigate('/levels')
        ->click('首頁')
        ->assertPathIs('/')
        ->assertNoSmoke();
});

test('landing page displays unified header, hero cta, weekly pace hint, and minimal footer', function () {
    SentenceClozeQuestion::factory()->create();

    visit('/')
        ->assertNoSmoke()
        ->assertSeeIn('@app-header', __('ui/common.nav.levels'))
        ->assertSeeIn('@app-header', __('ui/common.nav.login'))
        ->assertSeeIn('@app-footer', __('ui/common.footer.github'))
        ->assertSee(__('ui/welcome.srs.pace_title'))
        ->assertSee(__('ui/welcome.srs.pace_desc', [
            'total_days' => intdiv(
                array_sum(array_filter(
                    LearningProgress::STAGE_COOLDOWN_HOURS,
                    static fn (?int $hours): bool => $hours !== null,
                )),
                24,
            ),
            'stages' => LearningProgress::STAGE_MASTERED,
        ]))
        ->click('a:has-text("'.__('ui/welcome.hero.start_learning').'")')
        ->assertPathIs('/levels')
        ->assertSee(__('ui/learning.levels.weekly_pace_title'))
        ->assertSee(__('ui/learning.levels.weekly_pace_desc'))
        ->assertNoSmoke();
});

test('landing page hero workbench switches across real intro, cloze, and spelling cards', function () {
    $group = Group::factory()->withVocabularies(4)->create();
    SentenceClozeQuestion::factory()->for($group->vocabularies()->firstOrFail())->create();

    visit('/')
        ->assertNoSmoke()
        ->assertSeeIn('@hero-workbench-card', __('ui/learning.intro.card.badge'))
        ->click('[data-test="hero-workbench"] [role="tab"]:has-text("'.__('ui/welcome.hero.modes.cloze').'")')
        ->assertVisible('[data-test="sentence-cloze-stem"]')
        ->click('[data-test="hero-workbench-card"] [data-test="correct-option"]')
        ->assertVisible('[data-test="sentence-cloze-reveal"]')
        ->click('[data-test="hero-workbench"] [role="tab"]:has-text("'.__('ui/welcome.hero.modes.spelling').'")')
        ->assertSeeIn('@hero-workbench-card', __('ui/quiz.spelling.badge'))
        ->assertNoSmoke();
});

test('level detail page loads guest indexeddb progress and filters groups by status', function () {
    $level = Level::factory()
        ->withTranslation('zh_TW', '基礎入門')
        ->create();
    $groups = Group::factory()->count(4)->sequence(
        ['level_id' => $level->id, 'sequence' => 1],
        ['level_id' => $level->id, 'sequence' => 2],
        ['level_id' => $level->id, 'sequence' => 3],
        ['level_id' => $level->id, 'sequence' => 4],
    )->create();
    SentenceClozeQuestion::factory()->create();

    $page = visit('/');
    $this->seedGuestProgress($page, [
        $this->guestProgressRecord($groups[0], stage: 6),
        $this->guestProgressRecord($groups[1], stage: 2, nextReviewAt: now()->subHour()),
        $this->guestProgressRecord($groups[2], stage: 1, nextReviewAt: now()->addHours(6)),
    ]);

    $allLabel = __('ui/learning.level.filters.all', ['count' => 4]);
    $readyLabel = __('ui/learning.level.filters.ready', ['count' => 1]);
    $cooldownLabel = __('ui/learning.level.filters.cooldown', ['count' => 1]);
    $notStartedLabel = __('ui/learning.level.filters.not_started', ['count' => 1]);
    $completedLabel = __('ui/learning.level.filters.completed', ['count' => 1]);

    $page->navigate(route('levels.show', $level))
        ->assertNoSmoke()
        ->assertSee($allLabel)
        ->assertSee($readyLabel)
        ->assertSee($cooldownLabel)
        ->assertSee($notStartedLabel)
        ->assertSee($completedLabel)
        ->assertSee('25%')
        ->click("[role=\"tab\"]:has-text(\"{$completedLabel}\")")
        ->assertAriaAttribute("[role=\"tab\"]:has-text(\"{$completedLabel}\")", 'selected', 'true')
        ->assertPresent("a[href$=\"/groups/{$groups[0]->id}\"]")
        ->assertMissing("a[href$=\"/groups/{$groups[3]->id}/intro\"]")
        ->click("[role=\"tab\"]:has-text(\"{$readyLabel}\")")
        ->assertPresent("a[href$=\"/groups/{$groups[1]->id}\"]")
        ->assertMissing("a[href$=\"/groups/{$groups[0]->id}\"]")
        ->click("[role=\"tab\"]:has-text(\"{$allLabel}\")")
        ->assertPresent("a[href$=\"/groups/{$groups[0]->id}\"]")
        ->assertPresent("a[href$=\"/groups/{$groups[3]->id}/intro\"]")
        ->assertNoSmoke();
});

test('reset password page loads without javascript errors', function () {
    visit('/reset-password/test-token?email=test@example.com')
        ->assertNoSmoke();
});

test('two factor challenge page loads without javascript errors', function () {
    $user = User::factory()->withTwoFactor()->create();

    $this->withSession(['login.id' => $user->id]);

    visit('/two-factor-challenge')
        ->assertNoSmoke();
});
