<?php

declare(strict_types=1);

use App\Actions\GetLevels;
use App\Actions\GetLevelsProgress;
use App\Http\Controllers\LevelController;
use App\Models\Group;
use App\Models\LearningProgress;
use App\Models\Level;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

mutates([LevelController::class, GetLevels::class, GetLevelsProgress::class]);

test('guest can access levels page and sees inertia Levels component', function () {
    $response = $this->get(route('levels.index'));

    $response->assertOk();
    $response->assertInertia(
        fn (Assert $page) => $page
            ->component('levels/index/Page'),
    );
});

test('authenticated user can access levels page', function () {
    $user = LoginAsUser();

    $response = $this->get(route('levels.index'));

    $response->assertOk();
    $response->assertInertia(
        fn (Assert $page) => $page
            ->component('levels/index/Page'),
    );
});

test('levels page passes levels data loaded from database with null progress for guest', function () {
    $level = Level::factory()
        ->withTranslation('zh_TW', '等級 1', '基礎入門：核心常用 1,000 單字')
        ->create();

    $response = $this->get(route('levels.index'));

    $response->assertOk();
    $response->assertInertia(
        fn (Assert $page) => $page
            ->component('levels/index/Page')
            ->has('levels', 1)
            ->where('levels.0.id', $level->id)
            ->where('levels.0.name', '等級 1')
            ->where('levels.0.description', '基礎入門：核心常用 1,000 單字')
            ->where('levels.0.vocabularies_count', 0)
            ->where('levels.0.groups_count', 0)
            ->where('progress', null),
    );
});

test('levels page calculates mastery percentage correctly based on 6 stages per group for authenticated user',
    function () {
        $user = User::factory()->create();

        $level = Level::factory()
            ->withTranslation('zh_TW', '等級 1', '基礎入門：核心常用 1,000 單字')
            ->create();

        // Create 4 groups for this level (4 groups * 6 stages = 24 max stages)
        $groups = Group::factory()
            ->count(4)
            ->create([
                'level_id' => $level->id,
            ]);

        // Group 1: Stage 6 (fully mastered)
        LearningProgress::factory()->create([
            'user_id' => $user->id,
            'level_id' => $level->id,
            'group_id' => $groups[0]->id,
            'stage' => 6,
        ]);

        // Group 2: Stage 6 (fully mastered) -> total 12 stages out of 24 = 50%
        LearningProgress::factory()->create([
            'user_id' => $user->id,
            'level_id' => $level->id,
            'group_id' => $groups[1]->id,
            'stage' => 6,
        ]);

        $response = $this->actingAs($user)->get(route('levels.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('levels/index/Page')
            ->has('levels', 1)
            ->where('levels.0.id', $level->id)
            ->where('levels.0.groups_count', 4)
            ->where("progress.{$level->id}.total_stages", 12)
            ->where("progress.{$level->id}.max_stages", 24)
            ->where("progress.{$level->id}.mastery_percentage", 50));
    });

test('levels page calculates decimal mastery percentage for early progress', function () {
    $user = User::factory()->create();

    $level = Level::factory()
        ->withTranslation('zh_TW', '等級 1')
        ->create();

    $groups = Group::factory()
        ->count(3)
        ->create([
            'level_id' => $level->id,
        ]);

    // User completed 1 stage of 1 group out of 3 groups: 1 / 18 = 5.555...% -> 5.56%
    LearningProgress::factory()->create([
        'user_id' => $user->id,
        'level_id' => $level->id,
        'group_id' => $groups[0]->id,
        'stage' => 1,
    ]);

    $response = $this->actingAs($user)->get(route('levels.index'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('levels/index/Page')
        ->where("progress.{$level->id}.total_stages", 1)
        ->where("progress.{$level->id}.max_stages", 18)
        ->where("progress.{$level->id}.mastery_percentage", 5.56));
});
