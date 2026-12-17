<?php

declare(strict_types=1);

use App\Models\Vocabulary;
use App\Models\VocabularyTranslation;
use Illuminate\Support\Facades\Config;

test('vocabulary translation relation returns the translation matching active locale', function () {
    $vocabulary = Vocabulary::factory()
        ->withTranslation('zh_TW', '綿羊', '綿羊正在吃草。')
        ->withTranslation('ja', '羊', '羊が草を食べている。')
        ->create(['word' => 'sheep']);

    app()->setLocale('ja');

    $activeTranslation = $vocabulary->translation;

    app()->setLocale('zh_TW');
    $zhTwTranslation = $vocabulary->translation()->first();

    app()->setLocale('en_US');
    $missingTranslation = $vocabulary->translation()->first();

    expect($activeTranslation)
        ->toBeInstanceOf(VocabularyTranslation::class)
        ->locale->toBe('ja')
        ->definition->toBe('羊')
        ->example_translation->toBe('羊が草を食べている。')->and(
            $zhTwTranslation,
        )->toBeInstanceOf(VocabularyTranslation::class)
        ->locale->toBe('zh_TW')
        ->definition->toBe('綿羊')->and($missingTranslation)->toBeNull();
});

test('vocabulary returns localized definition and example translation from eager-loaded translation relation', function () {
    $vocabulary = Vocabulary::factory()
        ->withTranslation('zh_TW', '綿羊', '綿羊正在吃草。')
        ->withTranslation('ja', '羊', '羊が草を食べている。')
        ->withTranslation('zh_CN', '绵羊', '绵羊正在吃草。')
        ->create(['word' => 'sheep']);

    app()->setLocale('ja');
    $jaVocabulary = Vocabulary::query()->with('translation')->findOrFail($vocabulary->id);

    expect($jaVocabulary->definition)
        ->toBe('羊')
        ->and($jaVocabulary->example_translation)
        ->toBe('羊が草を食べている。');

    app()->setLocale('zh_CN');
    $zhCnVocabulary = Vocabulary::query()->with('translation')->findOrFail($vocabulary->id);

    expect($zhCnVocabulary->definition)
        ->toBe('绵羊')
        ->and($zhCnVocabulary->example_translation)
        ->toBe('绵羊正在吃草。');
});

test('vocabulary audio url accessors resolve configured r2 url and fallback to default cdn', function () {
    $vocabulary = Vocabulary::factory()->create(['word' => 'river']);

    Config::set('filesystems.disks.r2.url', 'https://cdn.example.com/');

    expect($vocabulary->word_audio_url)
        ->toBe("https://cdn.example.com/vocabulary/{$vocabulary->id}/word.mp3")
        ->and($vocabulary->sentence_audio_url)
        ->toBe("https://cdn.example.com/vocabulary/{$vocabulary->id}/sentence.mp3");

    Config::set('filesystems.disks.r2.url', '');

    expect($vocabulary->word_audio_url)
        ->toBe("https://assets.vomorize.com/vocabulary/{$vocabulary->id}/word.mp3")
        ->and($vocabulary->sentence_audio_url)
        ->toBe("https://assets.vomorize.com/vocabulary/{$vocabulary->id}/sentence.mp3");
});
