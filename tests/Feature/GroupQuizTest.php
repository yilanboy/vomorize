<?php

declare(strict_types=1);

use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\Level;
use App\Models\User;
use App\Models\Vocabulary;
use Carbon\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

test('guest can access group review quiz page and receives 20-step session payload', function () {
    $level = Level::factory()->withTranslation('zh_TW', '基礎入門')->create();
    $group = Group::factory()->create(['level_id' => $level->id, 'sequence' => 1]);

    Vocabulary::factory()->count(10)->create([
        'level_id' => $level->id,
        'group_id' => $group->id,
    ]);

    $response = $this->get(route('groups.quiz', $group));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('groups/quiz/Page')
        ->has('group')
        ->where('group.id', $group->id)
        ->where('progress', null)
        ->has('session.steps', 20)
        ->has('session.correct_audio_url')
        ->has('session.wrong_audio_url')
    );
});

test('unstarted member accessing group review quiz is redirected to group intro', function () {
    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    Vocabulary::factory()->count(10)->create([
        'level_id' => $level->id,
        'group_id' => $group->id,
    ]);

    // No progress record
    $this->actingAs($user)
        ->get(route('groups.quiz', $group))
        ->assertRedirect(route('groups.intro', $group));

    // Stage 0 progress record
    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
        'stage' => 0,
        'last_score' => 70,
    ]);

    $this->actingAs($user)
        ->get(route('groups.quiz', $group))
        ->assertRedirect(route('groups.intro', $group));
});

test('member whose group is in cooldown accessing group review quiz is redirected to group show', function () {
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
        'stage' => 2,
        'last_score' => 85,
        'next_review_at' => now()->addHours(10),
    ]);

    $this->actingAs($user)
        ->get(route('groups.quiz', $group))
        ->assertRedirect(route('groups.show', $group));
});

test('member can progress through stages 2 to 6 and mark group as completed', function () {
    Carbon::setTestNow('2026-10-25 08:00:00');

    $user = User::factory()->create();
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    Vocabulary::factory()->count(10)->create([
        'level_id' => $level->id,
        'group_id' => $group->id,
    ]);

    // Start at Stage 1 with expired cooldown (ready for Stage 2)
    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
        'stage' => 1,
        'last_score' => 85,
        'next_review_at' => now()->subMinute(),
    ]);

    // Access Stage 2 quiz
    $this->actingAs($user)
        ->get(route('groups.quiz', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('groups/quiz/Page')
            ->where('progress.stage', 1)
            ->where('progress.status', 'ready')
            ->has('session.steps', 20)
        );

    // Complete Stage 2 -> 3 -> 4 -> 5
    $cooldownHours = [2 => 72, 3 => 168, 4 => 336, 5 => 720];

    foreach ($cooldownHours as $expectedStage => $hours) {
        $this->actingAs($user)
            ->from(route('groups.quiz', $group))
            ->post(route('groups.progress.save', $group), ['score' => 80])
            ->assertRedirect(route('groups.quiz', $group));

        $progress = LearningProgress::where('user_id', $user->id)->where('group_id', $group->id)->firstOrFail();
        expect($progress->stage)->toBe($expectedStage);

        // Advance time past cooldown
        Carbon::setTestNow(now()->addHours($hours)->addMinute());
    }

    // Now at Stage 5, ready for Stage 6 final review: fail with 85 (< 90) -> 7 day (168h) stepped cooldown
    $this->actingAs($user)
        ->from(route('groups.quiz', $group))
        ->post(route('groups.progress.save', $group), ['score' => 85])
        ->assertRedirect(route('groups.quiz', $group));

    $progressAfterFail = LearningProgress::where('user_id', $user->id)->where('group_id', $group->id)->firstOrFail();
    expect($progressAfterFail->stage)->toBe(5)
        ->and($progressAfterFail->next_review_at?->toDateTimeString())->toBe(now()->addHours(168)->toDateTimeString());

    // During 7-day failure cooldown, visiting quiz redirects back to group show (consume flashed quiz_completed first like Inertia back())
    session()->forget('quiz_completed');
    $this->actingAs($user)
        ->get(route('groups.quiz', $group))
        ->assertRedirect(route('groups.show', $group));

    // Advance past 7-day failure cooldown
    Carbon::setTestNow(now()->addHours(168)->addMinute());

    // Pass Stage 6 with 95 (>= 90) -> group is marked completed!
    $this->actingAs($user)
        ->from(route('groups.quiz', $group))
        ->post(route('groups.progress.save', $group), ['score' => 95])
        ->assertRedirect(route('groups.quiz', $group));

    $completedProgress = LearningProgress::where('user_id', $user->id)->where('group_id', $group->id)->firstOrFail();
    expect($completedProgress->stage)->toBe(6)
        ->and($completedProgress->next_review_at)->toBeNull();

    // Verify group show reports status = completed
    $this->actingAs($user)
        ->get(route('groups.show', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('groups/show/Page')
            ->where('progress.stage', 6)
            ->where('progress.status', 'completed')
        );

    // Completed group can still access /groups/{group}/quiz for self-testing and stays completed even if score is 50
    $this->actingAs($user)
        ->get(route('groups.quiz', $group))
        ->assertOk();

    $this->actingAs($user)
        ->from(route('groups.quiz', $group))
        ->post(route('groups.progress.save', $group), ['score' => 50])
        ->assertRedirect(route('groups.quiz', $group));

    $afterSelfTest = LearningProgress::where('user_id', $user->id)->where('group_id', $group->id)->firstOrFail();
    expect($afterSelfTest->stage)->toBe(6)
        ->and($afterSelfTest->last_score)->toBe(95)
        ->and($afterSelfTest->next_review_at)->toBeNull();
});

test('saving group progress records study check-in and updates user streak', function () {
    Carbon::setTestNow('2026-10-25 10:00:00');

    $user = User::factory()->create([
        'current_streak' => 0,
        'longest_streak' => 0,
        'last_studied_date' => null,
    ]);
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    $this->actingAs($user)
        ->post(route('groups.progress.save', $group), ['score' => 85])
        ->assertRedirect();

    $user->refresh();
    expect($user->current_streak)->toBe(1)
        ->and($user->longest_streak)->toBe(1)
        ->and($user->last_studied_date?->toDateString())->toBe('2026-10-25');
});

test('saving group progress uses timezone cookie for midnight check-in boundary', function () {
    // 2026-10-25 16:30:00 UTC = 2026-10-26 00:30:00 Asia/Taipei
    $this->travelTo(Carbon::parse('2026-10-25 16:30:00', 'UTC'));

    $user = User::factory()->create([
        'current_streak' => 2,
        'longest_streak' => 5,
        'last_studied_date' => Carbon::parse('2026-10-25 15:00:00', 'UTC'),
    ]);
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    $this->actingAs($user)
        ->withUnencryptedCookie('timezone', 'Asia/Taipei')
        ->post(route('groups.progress.save', $group), ['score' => 85])
        ->assertRedirect();

    $user->refresh();
    expect($user->current_streak)->toBe(3)
        ->and($user->longest_streak)->toBe(5)
        ->and($user->last_studied_date?->utc()->toDateTimeString())->toBe('2026-10-25 16:30:00');
});
