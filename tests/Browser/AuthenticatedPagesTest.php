<?php

declare(strict_types=1);

use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\Level;
use App\Models\SentenceClozeQuestion;
use App\Models\User;

test('authenticated pages load without javascript errors', function (string $url) {
    $user = User::factory()->create();

    $this->actingAs($user);

    visit($url)
        ->assertNoSmoke();
})->with([
    'dashboard' => '/dashboard',
    'profile settings' => '/settings/profile',
    'appearance settings' => '/settings/appearance',
]);

test('dashboard shows core kpis, due reviews, and next recommendation for active users', function () {
    $level = Level::factory()->withTranslation('zh_TW', '基礎入門')->create();
    $groups = Group::factory()->count(3)->sequence(
        ['level_id' => $level->id, 'sequence' => 1],
        ['level_id' => $level->id, 'sequence' => 2],
        ['level_id' => $level->id, 'sequence' => 3],
    )->create();

    $user = User::factory()->create([
        'current_streak' => 4,
        'longest_streak' => 9,
        'last_studied_date' => now(),
    ]);

    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $groups[0]->id,
        'stage' => 2,
        'last_score' => 90,
        'next_review_at' => now()->subMinutes(15),
    ]);

    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $groups[1]->id,
        'stage' => 6,
        'last_score' => 100,
        'next_review_at' => null,
    ]);

    $this->actingAs($user);

    visit('/dashboard')
        ->assertNoSmoke()
        ->assertSee(__('ui/dashboard.kpis.streak'))
        ->assertSee(__('ui/dashboard.kpis.streak_checked_in'))
        ->assertSee(__('ui/dashboard.kpis.learning_words'))
        ->assertSee(__('ui/dashboard.kpis.mastered_words'))
        ->assertSee(__('ui/dashboard.action_center.due_title'))
        ->assertSee(__('ui/dashboard.action_center.start_quiz'))
        ->assertSee(__('ui/dashboard.action_center.recommended_new'))
        ->assertSee(__('ui/dashboard.action_center.start_learning'));
});

test('security settings page loads with confirmed password without javascript errors', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()]);

    visit('/settings/security')
        ->assertNoSmoke();
});

test('confirm password page loads without javascript errors', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    visit('/user/confirm-password')
        ->assertNoSmoke();
});

it('can click back button', function () {
    app()->setLocale('zh_TW');
    SentenceClozeQuestion::factory()->create();

    visit(route('home'))
        ->click(__('ui/common.nav.login'))
        ->assertPathIs('/login')
        ->click(__('ui/auth.back'))
        ->assertPathIs('/')
        ->click(__('ui/common.nav.login'))
        ->click(__('ui/auth.login.sign_up'))
        ->assertPathIs('/register')
        ->click(__('ui/auth.back'))
        ->assertPathIs('/login');
});

test('header hides home link and links logo to dashboard for authenticated users', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    visit('/levels')
        ->assertNoSmoke()
        ->assertSeeIn('@app-header', __('ui/common.nav.dashboard'))
        ->assertSeeIn('@app-header', __('ui/common.nav.levels'))
        ->assertSeeIn('@app-header', __('ui/common.nav.custom_quiz'))
        ->assertDontSeeIn('@app-header', __('ui/common.nav.home'))
        ->click('header span:text-is("Vomorize")')
        ->assertPathIs('/dashboard')
        ->assertNoSmoke();
});

test('mobile nav sheet hides home link and shows dashboard for authenticated users', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    visit('/levels')
        ->on()
        ->mobile()
        ->assertNoSmoke()
        ->assertVisible('@mobile-menu-button')
        ->click('@mobile-menu-button')
        ->assertSeeIn('@mobile-nav-sheet', __('ui/common.nav.dashboard'))
        ->assertSeeIn('@mobile-nav-sheet', __('ui/common.nav.levels'))
        ->assertSeeIn('@mobile-nav-sheet', __('ui/common.nav.custom_quiz'))
        ->assertDontSeeIn('@mobile-nav-sheet', __('ui/common.nav.home'));
});

test('email verification page loads without javascript errors', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user);

    visit('/email/verify')
        ->assertNoSmoke();
});

test('appearance settings switches between dark, light, and system themes', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $page = visit('/settings/appearance');

    $page
        ->assertNoSmoke()
        ->click('[role="radio"]:has-text("深色模式")')
        ->assertScript("document.documentElement.classList.contains('dark')", true)
        ->assertScript("localStorage.getItem('appearance')", 'dark')
        ->assertScript("document.cookie.includes('appearance=dark')", true)
        ->click('[role="radio"]:has-text("淺色模式")')
        ->assertScript("document.documentElement.classList.contains('dark')", false)
        ->assertScript("localStorage.getItem('appearance')", 'light')
        ->assertScript("document.cookie.includes('appearance=light')", true)
        ->click('[role="radio"]:has-text("跟隨系統")')
        ->assertScript("localStorage.getItem('appearance')", 'system')
        ->assertScript("document.cookie.includes('appearance=system')", true)
        ->assertNoSmoke();
});

test('dashboard cleared due reviews shows single custom quiz cta without recommending lower levels', function () {
    $level1 = Level::factory()->withTranslation('zh_TW', '基礎入門')->create();
    Group::factory()->create(['level_id' => $level1->id, 'sequence' => 1]);

    $level7 = Level::factory()->withTranslation('zh_TW', '額外補充')->create();
    $level7Group = Group::factory()->create(['level_id' => $level7->id, 'sequence' => 1]);

    $user = User::factory()->create();

    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level7->id,
        'group_id' => $level7Group->id,
        'stage' => 1,
        'last_score' => 90,
        'last_reviewed_at' => now()->subHour(),
        'next_review_at' => now()->addDay(),
    ]);

    $this->actingAs($user);

    visit('/dashboard')
        ->assertNoSmoke()
        ->assertSee(__('ui/dashboard.action_center.due_cleared_title'))
        ->assertSee(__('ui/dashboard.action_center.due_cleared_desc'))
        ->assertSee(__('ui/dashboard.action_center.go_custom_quiz'))
        ->assertDontSee('基礎入門')
        ->click(__('ui/dashboard.action_center.go_custom_quiz'))
        ->assertPathIs('/quiz')
        ->assertNoSmoke();
});
