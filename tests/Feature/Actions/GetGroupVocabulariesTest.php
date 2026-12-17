<?php

declare(strict_types=1);

use App\Actions\ForgetGroupVocabulariesCache;
use App\Actions\GetGroupVocabularies;
use App\Data\VocabularyData;
use App\Models\Group;
use App\Models\Level;
use App\Models\Vocabulary;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

test('caches group vocabularies as plain arrays per locale and avoids database queries on cache hit', function () {
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    Vocabulary::factory()->count(10)->create([
        'level_id' => $level->id,
        'group_id' => $group->id,
    ]);

    $action = app(GetGroupVocabularies::class);

    $first = $action->handle($group);
    expect($first)->toHaveCount(10)
        ->and($first[0])->toBeInstanceOf(VocabularyData::class);

    // Verify stored cache entry consists strictly of plain arrays (no serialized PHP objects)
    $rawCached = Cache::get(Group::vocabulariesCacheKey($group->id, app()->getLocale()));
    expect($rawCached)->toBeArray()
        ->and($rawCached[0])->toBeArray();

    DB::flushQueryLog();
    DB::enableQueryLog();

    $second = $action->handle($group);

    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($queries)->toBeEmpty()
        ->and($second)->toHaveCount(10)
        ->and($second[0]->id)->toBe($first[0]->id);
});

test('forget invalidates cached group vocabularies across all locales', function () {
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    $vocabs = Vocabulary::factory()->count(3)->create([
        'level_id' => $level->id,
        'group_id' => $group->id,
    ]);

    $action = app(GetGroupVocabularies::class);
    expect($action->handle($group))->toHaveCount(3);

    $vocabs->first()->update(['word' => 'updatedword']);
    app(ForgetGroupVocabulariesCache::class)->handle($group->id);

    $reloaded = $action->handle($group);
    expect(collect($reloaded)->pluck('word'))->toContain('updatedword');
});

test('does not cache empty group vocabulary lists', function () {
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);

    $action = app(GetGroupVocabularies::class);
    expect($action->handle($group))->toBe([]);

    Vocabulary::factory()->count(2)->create([
        'level_id' => $level->id,
        'group_id' => $group->id,
    ]);

    expect($action->handle($group))->toHaveCount(2);
});
