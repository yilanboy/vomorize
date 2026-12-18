<?php

declare(strict_types=1);

use App\Enums\Locale;
use App\Models\Group;
use App\Models\Level;
use App\Models\LevelTranslation;
use App\Models\SentenceClozeQuestion;
use App\Models\User;
use App\Models\Vocabulary;
use App\Models\VocabularyTranslation;
use Database\Seeders\DatabaseSeeder;

test('database seeder runs all seeders properly in testing environment', function () {
    $this->seed(DatabaseSeeder::class);

    $localeCount = count(Locale::values());

    expect(Level::count())
        ->toBe(7)
        ->and(LevelTranslation::count())
        ->toBe(7 * $localeCount)
        ->and(Group::count())
        ->toBe(700)
        ->and(Vocabulary::count())
        ->toBe(7000)
        ->and(VocabularyTranslation::count())
        ->toBe(7000 * $localeCount)
        ->and(SentenceClozeQuestion::count())
        ->toBe(7000)
        ->and(User::count())
        ->toBe(1);

    // Verify idempotency
    $this->seed(DatabaseSeeder::class);
    expect(User::count())->toBe(1);
});

test('database seeder does not create test user in production environment', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);

    $userExists = User::query()->where('email', 'test@example.com')->exists();

    expect(Level::count())
        ->toBe(7)
        ->and(Group::count())
        ->toBe(700)
        ->and(Vocabulary::count())
        ->toBe(7000)
        ->and($userExists)
        ->toBeFalse();
});
