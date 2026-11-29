<?php

declare(strict_types=1);

use App\Actions\RecordTodayCheckIn;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

afterEach(function () {
    Carbon::setTestNow();
});

test('first study session sets current and longest streak to 1', function () {
    Carbon::setTestNow('2026-10-25 10:00:00');

    $user = User::factory()->create([
        'current_streak' => 0,
        'longest_streak' => 0,
        'last_studied_date' => null,
    ]);

    $action = app(RecordTodayCheckIn::class);
    $action->handle($user);

    $user->refresh();
    expect($user->current_streak)->toBe(1)
        ->and($user->longest_streak)->toBe(1)
        ->and($user->last_studied_date?->toDateString())->toBe('2026-10-25');
});

test('studying on consecutive day increments streak and updates longest streak', function () {
    Carbon::setTestNow('2026-10-25 10:00:00');

    $user = User::factory()->create([
        'current_streak' => 3,
        'longest_streak' => 3,
        'last_studied_date' => Carbon::parse('2026-10-24 18:00:00'),
    ]);

    $action = app(RecordTodayCheckIn::class);
    $action->handle($user);

    $user->refresh();
    expect($user->current_streak)->toBe(4)
        ->and($user->longest_streak)->toBe(4)
        ->and($user->last_studied_date?->toDateString())->toBe('2026-10-25');
});

test('studying again on the same day does not change streak', function () {
    Carbon::setTestNow('2026-10-25 15:00:00');

    $user = User::factory()->create([
        'current_streak' => 5,
        'longest_streak' => 10,
        'last_studied_date' => Carbon::parse('2026-10-25 09:00:00'),
    ]);

    $action = app(RecordTodayCheckIn::class);
    $action->handle($user);

    $user->refresh();
    expect($user->current_streak)->toBe(5)
        ->and($user->longest_streak)->toBe(10)
        ->and($user->last_studied_date?->toDateTimeString())->toBe('2026-10-25 09:00:00');
});

test('studying after missing a day resets current streak to 1 while preserving longest streak', function () {
    Carbon::setTestNow('2026-10-25 10:00:00');

    $user = User::factory()->create([
        'current_streak' => 7,
        'longest_streak' => 14,
        'last_studied_date' => Carbon::parse('2026-10-23 20:00:00'),
    ]);

    $action = app(RecordTodayCheckIn::class);
    $action->handle($user);

    $user->refresh();
    expect($user->current_streak)->toBe(1)
        ->and($user->longest_streak)->toBe(14)
        ->and($user->last_studied_date?->toDateString())->toBe('2026-10-25');
});

test('studying across local midnight increments streak in user timezone while keeping last_studied_date in UTC', function () {
    // 2026-10-25 15:30:00 UTC = 2026-10-25 23:30:00 Asia/Taipei
    // 2026-10-25 16:30:00 UTC = 2026-10-26 00:30:00 Asia/Taipei (next local day, same UTC day)
    $userTaipei = User::factory()->create([
        'current_streak' => 3,
        'longest_streak' => 5,
        'last_studied_date' => Carbon::parse('2026-10-25 15:30:00', 'UTC'),
    ]);

    $userUtc = User::factory()->create([
        'current_streak' => 3,
        'longest_streak' => 5,
        'last_studied_date' => Carbon::parse('2026-10-25 15:30:00', 'UTC'),
    ]);

    $checkInAt = Carbon::parse('2026-10-25 16:30:00', 'UTC');
    $action = app(RecordTodayCheckIn::class);

    $action->handle($userTaipei, $checkInAt, 'Asia/Taipei');
    $action->handle($userUtc, $checkInAt, 'UTC');

    $userTaipei->refresh();
    $userUtc->refresh();

    expect($userTaipei->current_streak)->toBe(4)
        ->and($userTaipei->longest_streak)->toBe(5)
        ->and($userTaipei->last_studied_date?->utc()->toDateTimeString())->toBe('2026-10-25 16:30:00')
        ->and($userUtc->current_streak)->toBe(3)
        ->and($userUtc->last_studied_date?->utc()->toDateTimeString())->toBe('2026-10-25 15:30:00');
});

test('explicit now parameter controls day comparison independently of global test time', function () {
    Carbon::setTestNow('2026-10-30 12:00:00');

    $user = User::factory()->create([
        'current_streak' => 2,
        'longest_streak' => 4,
        'last_studied_date' => Carbon::parse('2026-10-24 10:00:00', 'UTC'),
    ]);

    $action = app(RecordTodayCheckIn::class);
    $action->handle($user, Carbon::parse('2026-10-25 08:00:00', 'UTC'));

    $user->refresh();
    expect($user->current_streak)->toBe(3)
        ->and($user->last_studied_date?->toDateTimeString())->toBe('2026-10-25 08:00:00');
});

test('invalid timezone falls back to UTC', function () {
    $user = User::factory()->create([
        'current_streak' => 3,
        'longest_streak' => 5,
        'last_studied_date' => Carbon::parse('2026-10-25 15:30:00', 'UTC'),
    ]);

    $action = app(RecordTodayCheckIn::class);
    $action->handle($user, Carbon::parse('2026-10-25 16:30:00', 'UTC'), 'Invalid/Timezone');

    $user->refresh();
    expect($user->current_streak)->toBe(3);
});

test('increments streak across midnight DST spring-forward and accepts legacy IANA aliases', function () {
    $action = app(RecordTodayCheckIn::class);

    // America/Havana skips 00:00 -> 01:00 on 2026-03-08
    $dstUser = User::factory()->create([
        'current_streak' => 3,
        'longest_streak' => 5,
        'last_studied_date' => Carbon::parse('2026-03-07 15:00:00', 'UTC'),
    ]);

    $action->handle($dstUser, Carbon::parse('2026-03-08 15:00:00', 'UTC'), 'America/Havana');

    // Asia/Chongqing is a legacy IANA alias for UTC+8
    $aliasUser = User::factory()->create([
        'current_streak' => 3,
        'longest_streak' => 5,
        'last_studied_date' => Carbon::parse('2026-10-25 15:30:00', 'UTC'),
    ]);

    $action->handle($aliasUser, Carbon::parse('2026-10-25 16:30:00', 'UTC'), 'Asia/Chongqing');

    $dstUser->refresh();
    $aliasUser->refresh();

    expect($dstUser->current_streak)->toBe(4)
        ->and($aliasUser->current_streak)->toBe(4);
});
