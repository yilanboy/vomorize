<?php

declare(strict_types=1);

use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\Level;
use App\Models\User;
use App\Models\Vocabulary;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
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
    $this->travelTo('2026-10-25 08:00:00');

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
            ->missing('nextReadyGroup')
            ->has('session.steps', 20)
        );

    // Complete Stage 2 -> 3 -> 4 -> 5
    $cooldownHours = [2 => 48, 3 => 96, 4 => 192, 5 => 384];

    foreach ($cooldownHours as $expectedStage => $hours) {
        $this->actingAs($user)
            ->postJson(route('groups.progress.save', $group), ['score' => 80])
            ->assertOk()
            ->assertJsonPath('progress.stage', $expectedStage)
            ->assertJsonPath('progress.status', 'cooldown');

        $progress = LearningProgress::where('user_id', $user->id)->where('group_id', $group->id)->firstOrFail();
        expect($progress->stage)->toBe($expectedStage)
            ->and($progress->last_passed)->toBeTrue();

        // Advance time past cooldown
        $this->travelTo(now()->addHours($hours)->addMinute());
    }

    // Now at Stage 5, ready for Stage 6 final review: fail with 85 (< 90) -> 4 day (96h) stepped cooldown
    $this->actingAs($user)
        ->postJson(route('groups.progress.save', $group), ['score' => 85])
        ->assertOk()
        ->assertJsonPath('progress.stage', 5)
        ->assertJsonPath('progress.status', 'cooldown');

    $progressAfterFail = LearningProgress::where('user_id', $user->id)->where('group_id', $group->id)->firstOrFail();
    expect($progressAfterFail->stage)->toBe(5)
        ->and($progressAfterFail->last_passed)->toBeFalse()
        ->and($progressAfterFail->next_review_at?->toDateTimeString())->toBe(now()->addHours(96)->toDateTimeString());

    // During 4-day failure cooldown, visiting quiz redirects back to group show
    $this->actingAs($user)
        ->get(route('groups.quiz', $group))
        ->assertRedirect(route('groups.show', $group));

    // Advance past 4-day failure cooldown
    $this->travelTo(now()->addHours(96)->addMinute());

    // Pass Stage 6 with 95 (>= 90) -> group is marked completed!
    $this->actingAs($user)
        ->postJson(route('groups.progress.save', $group), ['score' => 95])
        ->assertOk()
        ->assertJsonPath('progress.stage', 6)
        ->assertJsonPath('progress.status', 'completed');

    $completedProgress = LearningProgress::where('user_id', $user->id)->where('group_id', $group->id)->firstOrFail();
    expect($completedProgress->stage)->toBe(6)
        ->and($completedProgress->last_passed)->toBeTrue()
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
        ->postJson(route('groups.progress.save', $group), ['score' => 50])
        ->assertOk()
        ->assertJsonPath('progress.stage', 6)
        ->assertJsonPath('progress.status', 'completed');

    $afterSelfTest = LearningProgress::where('user_id', $user->id)->where('group_id', $group->id)->firstOrFail();
    expect($afterSelfTest->stage)->toBe(6)
        ->and($afterSelfTest->last_score)->toBe(95)
        ->and($afterSelfTest->last_passed)->toBeTrue()
        ->and($afterSelfTest->next_review_at)->toBeNull();
});

test('saving group progress records study check-in and updates user streak', function () {
    $this->travelTo('2026-10-25 10:00:00');

    $user = User::factory()->create([
        'current_streak' => 0,
        'longest_streak' => 0,
        'last_studied_date' => null,
    ]);
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    $this->actingAs($user)
        ->postJson(route('groups.progress.save', $group), ['score' => 85])
        ->assertOk();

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
        ->withCredentials()
        ->withUnencryptedCookie('timezone', 'Asia/Taipei')
        ->postJson(route('groups.progress.save', $group), ['score' => 85])
        ->assertOk();

    $user->refresh();
    expect($user->current_streak)->toBe(3)
        ->and($user->longest_streak)->toBe(5)
        ->and($user->last_studied_date?->utc()->toDateTimeString())->toBe('2026-10-25 16:30:00');
});

test('group review quiz includes highest-priority nextReadyGroup excluding current, cooldown, completed, and unstarted groups', function () {
    $user = User::factory()->create();
    $level = Level::factory()->withTranslation('zh_TW', '基礎入門')->create();
    $groups = Group::factory()->count(6)->sequence(
        ['level_id' => $level->id, 'sequence' => 1],
        ['level_id' => $level->id, 'sequence' => 2],
        ['level_id' => $level->id, 'sequence' => 3],
        ['level_id' => $level->id, 'sequence' => 4],
        ['level_id' => $level->id, 'sequence' => 5],
        ['level_id' => $level->id, 'sequence' => 6],
    )->create();

    foreach ($groups as $g) {
        Vocabulary::factory()->count(10)->create([
            'level_id' => $level->id,
            'group_id' => $g->id,
        ]);
    }

    // Current group (ready)
    LearningProgress::factory()->readyForReview()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $groups[0]->id,
    ]);

    // Group 2: ready, passed earlier (due 30 mins ago)
    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $groups[1]->id,
        'stage' => 2,
        'last_score' => 90,
        'last_reviewed_at' => now()->subDays(2),
        'next_review_at' => now()->subMinutes(30),
    ]);

    // Group 3: ready, failed Stage 2 (due 5 mins ago) -> should sort FIRST (failed before passed)
    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $groups[2]->id,
        'stage' => 1,
        'last_score' => 70,
        'last_reviewed_at' => now()->subDay(),
        'next_review_at' => now()->subMinutes(5),
    ]);

    // Group 4: in cooldown -> excluded
    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $groups[3]->id,
        'stage' => 2,
        'last_score' => 85,
        'next_review_at' => now()->addHours(4),
    ]);

    // Group 5: completed (Stage 6) -> excluded
    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $groups[4]->id,
        'stage' => 6,
        'last_score' => 95,
        'next_review_at' => null,
    ]);

    // Group 6: stage 0 (unstarted / stage 1 failed) -> excluded
    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $groups[5]->id,
        'stage' => 0,
        'last_score' => 60,
        'next_review_at' => null,
    ]);

    $this->actingAs($user)
        ->get(route('groups.quiz', $groups[0]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('groups/quiz/Page')
            ->missing('nextReadyGroup')
        );

    $this->actingAs($user)
        ->postJson(route('groups.progress.save', $groups[0]), ['score' => 90])
        ->assertOk()
        ->assertJsonPath('next_ready_group.group_id', $groups[2]->id)
        ->assertJsonPath('next_ready_group.target_stage', 2)
        ->assertJsonPath('next_ready_group.review_url', "/groups/{$groups[2]->id}/quiz")
        ->assertJsonPath('next_ready_group.remaining_count', 2);
});

test('saving group progress returns null next_ready_group when no other groups are ready', function () {
    $user = User::factory()->create();
    $level = Level::factory()->withTranslation('zh_TW', '基礎入門')->create();
    $group = Group::factory()->create(['level_id' => $level->id, 'sequence' => 1]);
    $cooldownGroup = Group::factory()->create(['level_id' => $level->id, 'sequence' => 2]);

    Vocabulary::factory()->count(10)->create([
        'level_id' => $level->id,
        'group_id' => $group->id,
    ]);

    LearningProgress::factory()->readyForReview()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
    ]);

    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $cooldownGroup->id,
        'stage' => 2,
        'last_score' => 90,
        'next_review_at' => now()->addHours(12),
    ]);

    $this->actingAs($user)
        ->get(route('groups.quiz', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('groups/quiz/Page')
            ->missing('nextReadyGroup')
        );

    $this->actingAs($user)
        ->postJson(route('groups.progress.save', $group), ['score' => 90])
        ->assertOk()
        ->assertJsonPath('next_ready_group', null);
});

test('posting group progress while group is in cooldown does not advance stage or increment streak', function () {
    $this->travelTo('2026-10-25 10:00:00');

    $user = User::factory()->create([
        'current_streak' => 0,
        'longest_streak' => 0,
        'last_studied_date' => null,
    ]);
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    $existingNextReviewAt = now()->addHours(12);
    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
        'stage' => 2,
        'last_score' => 85,
        'next_review_at' => $existingNextReviewAt,
    ]);

    $this->actingAs($user)
        ->postJson(route('groups.progress.save', $group), ['score' => 100])
        ->assertOk()
        ->assertJsonPath('progress.stage', 2)
        ->assertJsonPath('progress.status', 'cooldown');

    $progress = LearningProgress::where('user_id', $user->id)->where('group_id', $group->id)->firstOrFail();
    expect($progress->stage)->toBe(2)
        ->and($progress->last_score)->toBe(85)
        ->and($progress->next_review_at?->toDateTimeString())->toBe($existingNextReviewAt->toDateTimeString());

    expect($user->fresh()->current_streak)->toBe(0);
});

test('group review quiz page queries learning_progress only once for an authenticated user', function () {
    $user = User::factory()->create();
    $level = Level::factory()->withTranslation('zh_TW', '基礎入門')->create();
    $group = Group::factory()->create(['level_id' => $level->id, 'sequence' => 1]);

    Vocabulary::factory()->count(10)->create([
        'level_id' => $level->id,
        'group_id' => $group->id,
    ]);

    LearningProgress::factory()->readyForReview()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $group->id,
    ]);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->actingAs($user)
        ->get(route('groups.quiz', $group))
        ->assertOk();

    $learningProgressQueries = collect(DB::getQueryLog())
        ->filter(fn (array $entry): bool => str_contains($entry['query'], 'learning_progress'));

    DB::disableQueryLog();

    expect($learningProgressQueries)->toHaveCount(1);
});
