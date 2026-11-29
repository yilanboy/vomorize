<?php

declare(strict_types=1);

use App\Actions\GetUserStreak;
use App\Models\User;
use Carbon\Carbon;

it('returns the user streak', function () {
    $user = User::factory()->create([
        'current_streak' => 5,
        'longest_streak' => 10,
        'last_studied_date' => now(),
    ]);

    $getUserStreak = app()->make(GetUserStreak::class);
    $streak = $getUserStreak->handle($user);

    expect($streak['current'])
        ->toBe(5)
        ->and($streak['longest'])
        ->toBe(10)
        ->and($streak['is_checked_in_today'])
        ->toBe(true);
});

it('returns false when not checked in today but keeps current streak when studied yesterday', function () {
    $user = User::factory()->create([
        'current_streak' => 5,
        'longest_streak' => 10,
        'last_studied_date' => now()->subDays(1),
    ]);

    $getUserStreak = app()->make(GetUserStreak::class);
    $streak = $getUserStreak->handle($user);

    expect($streak['current'])->toBe(5)
        ->and($streak['longest'])->toBe(10)
        ->and($streak['is_checked_in_today'])->toBe(false);
});

it('resets displayed current streak to zero when user missed a day while preserving longest streak', function () {
    $user = User::factory()->create([
        'current_streak' => 5,
        'longest_streak' => 10,
        'last_studied_date' => now()->subDays(2),
    ]);

    $getUserStreak = app()->make(GetUserStreak::class);
    $streak = $getUserStreak->handle($user);

    expect($streak['current'])->toBe(0)
        ->and($streak['longest'])->toBe(10)
        ->and($streak['is_checked_in_today'])->toBe(false);
});

it('evaluates streak boundaries at local midnight for the given timezone', function () {
    // 2026-10-25 16:30:00 UTC is 2026-10-26 00:30:00 in Asia/Taipei (UTC+8)
    $now = Carbon::parse('2026-10-25 16:30:00', 'UTC');
    $getUserStreak = app()->make(GetUserStreak::class);

    // Last studied at 2026-10-25 15:00:00 UTC (2026-10-25 23:00:00 Asia/Taipei -> yesterday in Taipei, today in UTC)
    $yesterdayInTaipeiUser = User::factory()->create([
        'current_streak' => 5,
        'longest_streak' => 10,
        'last_studied_date' => Carbon::parse('2026-10-25 15:00:00', 'UTC'),
    ]);

    $taipeiStreak = $getUserStreak->handle($yesterdayInTaipeiUser, 'Asia/Taipei', $now);
    $utcStreak = $getUserStreak->handle($yesterdayInTaipeiUser, 'UTC', $now);

    expect($taipeiStreak['current'])->toBe(5)
        ->and($taipeiStreak['is_checked_in_today'])->toBeFalse()
        ->and($utcStreak['current'])->toBe(5)
        ->and($utcStreak['is_checked_in_today'])->toBeTrue();

    // Last studied at 2026-10-24 15:00:00 UTC (2026-10-24 23:00:00 Asia/Taipei -> 2 days ago in Taipei, 1 day ago in UTC)
    $expiredInTaipeiUser = User::factory()->create([
        'current_streak' => 5,
        'longest_streak' => 10,
        'last_studied_date' => Carbon::parse('2026-10-24 15:00:00', 'UTC'),
    ]);

    $expiredTaipeiStreak = $getUserStreak->handle($expiredInTaipeiUser, 'Asia/Taipei', $now);
    $aliveUtcStreak = $getUserStreak->handle($expiredInTaipeiUser, 'UTC', $now);

    expect($expiredTaipeiStreak['current'])->toBe(0)
        ->and($expiredTaipeiStreak['longest'])->toBe(10)
        ->and($expiredTaipeiStreak['is_checked_in_today'])->toBeFalse()
        ->and($aliveUtcStreak['current'])->toBe(5)
        ->and($aliveUtcStreak['is_checked_in_today'])->toBeFalse();
});

it('preserves streak across midnight DST spring-forward and accepts legacy IANA aliases', function () {
    $getUserStreak = app()->make(GetUserStreak::class);

    // America/Havana skips 00:00 -> 01:00 on 2026-03-08
    $dstUser = User::factory()->create([
        'current_streak' => 5,
        'longest_streak' => 10,
        'last_studied_date' => Carbon::parse('2026-03-07 15:00:00', 'UTC'),
    ]);

    $dstStreak = $getUserStreak->handle(
        $dstUser,
        'America/Havana',
        Carbon::parse('2026-03-08 15:00:00', 'UTC'),
    );

    expect($dstStreak['current'])->toBe(5)
        ->and($dstStreak['is_checked_in_today'])->toBeFalse();

    // Asia/Chongqing is a legacy IANA alias for UTC+8 (not UTC)
    $aliasUser = User::factory()->create([
        'current_streak' => 5,
        'longest_streak' => 10,
        'last_studied_date' => Carbon::parse('2026-10-25 15:00:00', 'UTC'), // 2026-10-25 23:00 in Asia/Chongqing
    ]);

    $aliasStreak = $getUserStreak->handle(
        $aliasUser,
        'Asia/Chongqing',
        Carbon::parse('2026-10-25 16:30:00', 'UTC'), // 2026-10-26 00:30 in Asia/Chongqing
    );

    expect($aliasStreak['current'])->toBe(5)
        ->and($aliasStreak['is_checked_in_today'])->toBeFalse();
});
