<?php

declare(strict_types=1);

use App\Http\Resources\GroupResource;
use App\Http\Resources\LevelResource;
use App\Http\Resources\PasskeyResource;
use App\Http\Resources\UserResource;
use App\Http\Resources\VocabularyResource;
use App\Models\Group;
use App\Models\Level;
use App\Models\User;
use App\Models\Vocabulary;
use Inertia\Testing\AssertableInertia as Assert;

test('api resources serialize without an outer data wrapper for single items and collections', function () {
    $level = Level::factory()
        ->withTranslation('zh_TW', '等級 1', '基礎單字')
        ->create();
    $levels = Level::query()->with('translation')->withCount(['vocabularies', 'groups'])->get();

    $singlePayload = LevelResource::make($levels->firstOrFail())->toResponse(request())->getData(true);
    $collectionPayload = LevelResource::collection($levels)->toResponse(request())->getData(true);

    expect($singlePayload)
        ->toBeArray()
        ->not->toHaveKey('data')
        ->and($singlePayload['id'])->toBe($level->id)
        ->and($singlePayload['name'])->toBe('等級 1')
        ->and($collectionPayload)
        ->toBeList()
        ->not->toHaveKey('data')
        ->and($collectionPayload[0]['id'])->toBe($level->id);
});

test('user resource and shared inertia auth prop expose only whitelisted user attributes', function () {
    $user = User::factory()->create([
        'current_streak' => 7,
        'longest_streak' => 14,
        'last_studied_date' => now(),
    ]);

    $payload = UserResource::make($user)->resolve();

    expect($payload)->toHaveKeys(['id', 'name', 'email', 'email_verified_at', 'created_at', 'updated_at'])
        ->and($payload)->not->toHaveKeys([
            'current_streak',
            'longest_streak',
            'last_studied_date',
            'two_factor_confirmed_at',
            'password',
            'remember_token',
        ]);

    $this->actingAs($user)
        ->get(route('levels.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.id', $user->id)
            ->where('auth.user.email', $user->email)
            ->missing('auth.user.current_streak')
            ->missing('auth.user.longest_streak')
            ->missing('auth.user.last_studied_date')
            ->missing('auth.user.two_factor_confirmed_at')
        );
});

test('level resource falls back to empty strings when translation is missing', function () {
    $level = Level::factory()->create();
    $level->translations()->delete();
    $level->load('translation');

    $payload = LevelResource::make($level)->resolve();

    expect($payload)->toBe([
        'id' => $level->id,
        'name' => '',
        'description' => '',
    ]);
});

test('group resource respects strict mode on compact selections and supports adjacent group links', function () {
    $level = Level::factory()->withTranslation('zh_TW', '基礎入門')->create();
    $groups = Group::factory()->count(3)->sequence(
        ['level_id' => $level->id, 'sequence' => 1],
        ['level_id' => $level->id, 'sequence' => 2],
        ['level_id' => $level->id, 'sequence' => 3],
    )->create();

    $compactGroup = $level->groups()->orderBy('sequence')->firstOrFail(['id', 'sequence']);
    $compactPayload = GroupResource::make($compactGroup)->resolve();

    expect($compactPayload)->toBe([
        'id' => $groups[0]->id,
        'sequence' => 1,
        'vocabularies_count' => Group::VOCABULARY_PER_GROUP,
    ]);

    $detailGroup = $groups[1];
    $detailGroup->load('level.translation');
    $detailGroup->loadCount('vocabularies');
    $detailPayload = GroupResource::make($detailGroup)
        ->withAdjacentGroups($groups[0]->id, $groups[2]->id)
        ->resolve();

    expect($detailPayload)->toBe([
        'id' => $detailGroup->id,
        'sequence' => 2,
        'level_id' => $level->id,
        'level_name' => '基礎入門',
        'vocabularies_count' => 0,
        'prev_group_id' => $groups[0]->id,
        'next_group_id' => $groups[2]->id,
    ]);
});

test('vocabulary resource includes group_id when selected and formats audio urls', function () {
    $level = Level::factory()->create();
    $group = Group::factory()->create(['level_id' => $level->id]);
    $vocabulary = Vocabulary::factory()
        ->withTranslation('zh_TW', '放棄', '他們放棄了計畫。')
        ->create([
            'level_id' => $level->id,
            'group_id' => $group->id,
            'word' => 'abandon',
        ]);
    $vocabulary->load('translation');

    $payload = VocabularyResource::make($vocabulary)->resolve();

    expect($payload)->toMatchArray([
        'id' => $vocabulary->id,
        'group_id' => $group->id,
        'word' => 'abandon',
        'definition' => '放棄',
        'example_translation' => '他們放棄了計畫。',
    ])
        ->and($payload['word_audio_url'])->toEndWith("/vocabulary/{$vocabulary->id}/word.mp3")
        ->and($payload['sentence_audio_url'])->toEndWith("/vocabulary/{$vocabulary->id}/sentence.mp3");
});

test('passkey resource transforms passkey attributes for security settings', function () {
    $user = User::factory()->create();
    $passkey = $user->passkeys()->create([
        'name' => 'MacBook Pro Touch ID',
        'credential_id' => 'cred-test-id',
        'credential' => ['publicKey' => 'test'],
    ]);

    $payload = PasskeyResource::make($passkey)->resolve();

    expect($payload)
        ->toBeArray()
        ->toHaveKeys(['id', 'name', 'authenticator', 'created_at_diff', 'last_used_at_diff'])
        ->and($payload['id'])->toBe($passkey->id)
        ->and($payload['name'])->toBe('MacBook Pro Touch ID')
        ->and($payload['last_used_at_diff'])->toBeNull();
});
