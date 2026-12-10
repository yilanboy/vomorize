<?php

declare(strict_types=1);

use App\Actions\GetUserStreak;
use App\Models\User;
use Carbon\Carbon;
use Random\Engine\Mt19937;
use Random\Randomizer;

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

    expect($streak['current'])
        ->toBe(5)
        ->and($streak['longest'])
        ->toBe(10)
        ->and($streak['is_checked_in_today'])
        ->toBe(false);
});

it('resets displayed current streak to zero when user missed a day while preserving longest streak', function () {
    $user = User::factory()->create([
        'current_streak' => 5,
        'longest_streak' => 10,
        'last_studied_date' => now()->subDays(2),
    ]);

    $getUserStreak = app()->make(GetUserStreak::class);
    $streak = $getUserStreak->handle($user);

    expect($streak['current'])
        ->toBe(0)
        ->and($streak['longest'])
        ->toBe(10)
        ->and($streak['is_checked_in_today'])
        ->toBe(false);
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

    expect($taipeiStreak['current'])
        ->toBe(5)
        ->and($taipeiStreak['is_checked_in_today'])
        ->toBeFalse()
        ->and($utcStreak['current'])
        ->toBe(5)
        ->and($utcStreak['is_checked_in_today'])
        ->toBeTrue();

    // Last studied at 2026-10-24 15:00:00 UTC (2026-10-24 23:00:00 Asia/Taipei -> 2 days ago in Taipei, 1 day ago in UTC)
    $expiredInTaipeiUser = User::factory()->create([
        'current_streak' => 5,
        'longest_streak' => 10,
        'last_studied_date' => Carbon::parse('2026-10-24 15:00:00', 'UTC'),
    ]);

    $expiredTaipeiStreak = $getUserStreak->handle($expiredInTaipeiUser, 'Asia/Taipei', $now);
    $aliveUtcStreak = $getUserStreak->handle($expiredInTaipeiUser, 'UTC', $now);

    expect($expiredTaipeiStreak['current'])
        ->toBe(0)
        ->and($expiredTaipeiStreak['longest'])
        ->toBe(10)
        ->and($expiredTaipeiStreak['is_checked_in_today'])
        ->toBeFalse()
        ->and($aliveUtcStreak['current'])
        ->toBe(5)
        ->and($aliveUtcStreak['is_checked_in_today'])
        ->toBeFalse();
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

    expect($dstStreak['current'])->toBe(5)->and($dstStreak['is_checked_in_today'])->toBeFalse();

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

    expect($aliasStreak['current'])->toBe(5)->and($aliasStreak['is_checked_in_today'])->toBeFalse();
});

it('satisfies local calendar day streak visibility invariants across randomized UTC timestamps and timezones', function () {
    $timezones = [
        'UTC',
        'Asia/Taipei',
        'America/New_York',
        'America/Havana',
        'Asia/Kolkata',
        'Pacific/Kiritimati',
        'Pacific/Honolulu',
        'Europe/London',
    ];

    $getUserStreak = app()->make(GetUserStreak::class);
    $user = User::factory()->create();
    $baseUtc = Carbon::parse('2026-03-01 00:00:00', 'UTC');
    $rng = new Randomizer(new Mt19937(20261210));

    for ($trial = 0; $trial < 80; $trial++) {
        $timezone = $timezones[$rng->getInt(0, count($timezones) - 1)];
        $storedCurrent = $rng->getInt(1, 30);
        $storedLongest = $storedCurrent + $rng->getInt(0, 20);
        $lastStudiedUtc = $baseUtc->copy()->addMinutes($rng->getInt(0, 60 * 24 * 250));
        $nowUtc = $lastStudiedUtc->copy()->addMinutes($rng->getInt(0, 60 * 24 * 4));

        $user->forceFill([
            'current_streak' => $storedCurrent,
            'longest_streak' => $storedLongest,
            'last_studied_date' => $lastStudiedUtc,
        ]);

        $streak = $getUserStreak->handle($user, $timezone, $nowUtc);

        $localLastDate = $lastStudiedUtc->copy()->setTimezone($timezone)->toDateString();
        $localNowDate = $nowUtc->copy()->setTimezone($timezone)->toDateString();
        $dayDiff = (int) Carbon::createFromFormat('Y-m-d', $localLastDate, 'UTC')
            ->startOfDay()
            ->diffInDays(Carbon::createFromFormat('Y-m-d', $localNowDate, 'UTC')->startOfDay(), false);

        if ($dayDiff === 0) {
            expect($streak['current'])->toBe($storedCurrent)->and($streak['is_checked_in_today'])->toBeTrue();
        } elseif ($dayDiff === 1) {
            expect($streak['current'])->toBe($storedCurrent)->and($streak['is_checked_in_today'])->toBeFalse();
        } else {
            expect($streak['current'])->toBe(0)->and($streak['is_checked_in_today'])->toBeFalse();
        }

        expect($streak['longest'])->toBe($storedLongest);
    }
});
