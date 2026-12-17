<?php

declare(strict_types=1);

use App\Actions\GetAdjacentGroupIds;
use App\Models\Group;
use App\Models\Level;

test('resolves previous and next group IDs by sequence within the same level', function () {
    $level = Level::factory()->create();
    $first = Group::factory()->create(['level_id' => $level->id, 'sequence' => 1]);
    $middle = Group::factory()->create(['level_id' => $level->id, 'sequence' => 3]);
    $last = Group::factory()->create(['level_id' => $level->id, 'sequence' => 5]);

    $action = app(GetAdjacentGroupIds::class);

    expect($action->handle($first))->toBe([
        'prev_group_id' => null,
        'next_group_id' => $middle->id,
    ])->and($action->handle($middle))->toBe([
        'prev_group_id' => $first->id,
        'next_group_id' => $last->id,
    ])->and($action->handle($last))->toBe([
        'prev_group_id' => $middle->id,
        'next_group_id' => null,
    ]);
});

test('ignores groups belonging to other levels when resolving adjacent group IDs', function () {
    $levelA = Level::factory()->create();
    $levelB = Level::factory()->create();

    Group::factory()->create(['level_id' => $levelB->id, 'sequence' => 1]);
    $target = Group::factory()->create(['level_id' => $levelA->id, 'sequence' => 2]);
    Group::factory()->create(['level_id' => $levelB->id, 'sequence' => 3]);

    $action = app(GetAdjacentGroupIds::class);

    expect($action->handle($target))->toBe([
        'prev_group_id' => null,
        'next_group_id' => null,
    ]);
});
