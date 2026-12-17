<?php

declare(strict_types=1);

use App\Actions\ResolveQuizStageTransition;
use Carbon\CarbonImmutable;

test('stage 1 pass advances to stage 1 with 24h cooldown and fail stays at stage 0 with no cooldown', function () {
    $action = new ResolveQuizStageTransition;
    $now = CarbonImmutable::parse('2026-10-25 10:00:00', 'UTC');

    $passed = $action->handle(0, 80, $now);
    expect($passed['stage'])->toBe(1)
        ->and($passed['is_passed'])->toBeTrue()
        ->and($passed['next_review_at']?->toIso8601String())->toBe($now->addHours(24)->toIso8601String());

    $failed = $action->handle(0, 79, $now);
    expect($failed['stage'])->toBe(0)
        ->and($failed['is_passed'])->toBeFalse()
        ->and($failed['next_review_at'])->toBeNull();
});

test('stages 2 to 5 apply stepped pass and failure cooldowns', function (
    int $currentStage,
    int $expectedPassHours,
    int $expectedFailHours,
) {
    $action = new ResolveQuizStageTransition;
    $now = CarbonImmutable::parse('2026-10-25 10:00:00', 'UTC');

    $passed = $action->handle($currentStage, 80, $now);
    expect($passed['stage'])->toBe($currentStage + 1)
        ->and($passed['is_passed'])->toBeTrue()
        ->and($passed['next_review_at']?->toIso8601String())->toBe($now->addHours($expectedPassHours)->toIso8601String());

    $failed = $action->handle($currentStage, 70, $now);
    expect($failed['stage'])->toBe($currentStage)
        ->and($failed['is_passed'])->toBeFalse()
        ->and($failed['next_review_at']?->toIso8601String())->toBe($now->addHours($expectedFailHours)->toIso8601String());
})->with([
    'stage 1 -> 2' => [1, 48, 24],
    'stage 2 -> 3' => [2, 96, 24],
    'stage 3 -> 4' => [3, 192, 48],
    'stage 4 -> 5' => [4, 384, 48],
]);

test('stage 5 to 6 mastered transition requires 90 percent pass threshold and applies 96h failure cooldown', function () {
    $action = new ResolveQuizStageTransition;
    $now = CarbonImmutable::parse('2026-10-25 10:00:00', 'UTC');

    $passed = $action->handle(5, 90, $now);
    expect($passed['stage'])->toBe(6)
        ->and($passed['is_passed'])->toBeTrue()
        ->and($passed['next_review_at'])->toBeNull();

    $failed = $action->handle(5, 85, $now);
    expect($failed['stage'])->toBe(5)
        ->and($failed['is_passed'])->toBeFalse()
        ->and($failed['next_review_at']?->toIso8601String())->toBe($now->addHours(96)->toIso8601String());
});
