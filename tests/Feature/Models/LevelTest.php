<?php

declare(strict_types=1);

use App\Models\Group;
use App\Models\Level;
use App\Models\LevelTranslation;

test('level translation relation returns the translation matching active locale', function () {
    $level = Level::factory()
        ->withTranslation('zh_TW', '基礎入門', '繁中描述')
        ->withTranslation('ja', '基礎入門 (JA)', '日本語説明')
        ->create();

    app()->setLocale('ja');

    $activeTranslation = $level->translation;

    app()->setLocale('zh_TW');
    $zhTwTranslation = $level->translation()->first();

    app()->setLocale('en_US');
    $missingTranslation = $level->translation()->first();

    expect($activeTranslation)
        ->toBeInstanceOf(LevelTranslation::class)
        ->locale->toBe('ja')
        ->name->toBe('基礎入門 (JA)')
        ->description->toBe('日本語説明');

    expect($zhTwTranslation)
        ->toBeInstanceOf(LevelTranslation::class)
        ->locale->toBe('zh_TW')
        ->name->toBe('基礎入門');

    expect($missingTranslation)->toBeNull();
});

test('level returns localized name and description from eager-loaded translation relation', function () {
    $level = Level::factory()
        ->withTranslation('zh_TW', '基礎入門', '繁中描述')
        ->withTranslation('ja', '基礎入門 (JA)', '日本語説明')
        ->withTranslation('zh_CN', '基础入门', '简中描述')
        ->create();

    app()->setLocale('ja');
    $jaLevel = Level::query()->with('translation')->findOrFail($level->id);

    expect($jaLevel->name)->toBe('基礎入門 (JA)')
        ->and($jaLevel->description)->toBe('日本語説明');

    app()->setLocale('zh_CN');
    $zhCnLevel = Level::query()->with('translation')->findOrFail($level->id);

    expect($zhCnLevel->name)->toBe('基础入门')
        ->and($zhCnLevel->description)->toBe('简中描述');
});

test('level groups relation returns groups ordered by sequence ascending', function () {
    $level = Level::factory()->create();
    $otherLevel = Level::factory()->create();

    Group::factory()->create(['level_id' => $level->id, 'sequence' => 3]);
    Group::factory()->create(['level_id' => $level->id, 'sequence' => 1]);
    Group::factory()->create(['level_id' => $level->id, 'sequence' => 2]);
    Group::factory()->create(['level_id' => $otherLevel->id, 'sequence' => 1]);

    $groups = $level->groups;

    expect($groups)
        ->toHaveCount(3)
        ->each->toBeInstanceOf(Group::class);

    expect($groups->pluck('sequence')->all())->toBe([1, 2, 3]);
});
