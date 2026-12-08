<?php

declare(strict_types=1);

use App\Enums\Locale;
use App\Http\Middleware\HandleInertiaRequests;

test('all supported locales have complete non-empty level translations matching root levels', function () {
    $dataDir = dirname(__DIR__, 2).'/database/data';
    $levelsFile = "{$dataDir}/levels.php";

    expect(file_exists($levelsFile))->toBeTrue();

    /** @var list<int> $levelIds */
    $levelIds = require $levelsFile;
    expect($levelIds)->toBe([1, 2, 3, 4, 5, 6, 7]);

    foreach (Locale::values() as $locale) {
        $localeLevelsFile = "{$dataDir}/{$locale}/levels.php";
        expect(file_exists($localeLevelsFile))->toBeTrue();

        /** @var array<int, array{name: string, description: string}> $translations */
        $translations = require $localeLevelsFile;

        expect(array_keys($translations))->toBe($levelIds);

        foreach ($levelIds as $levelId) {
            expect(trim($translations[$levelId]['name']))->not->toBeEmpty()
                ->and(trim($translations[$levelId]['description']))->not->toBeEmpty();
        }
    }
});

test('all supported locales have complete non-empty vocabulary translations matching root vocabularies', function () {
    $dataDir = dirname(__DIR__, 2).'/database/data';
    $expectedCoreVocabIds = [];

    for ($levelId = 1; $levelId <= 7; $levelId++) {
        $coreFile = "{$dataDir}/level_{$levelId}_vocabulary.php";
        expect(file_exists($coreFile))->toBeTrue();

        /** @var array<string, array<int, array{id: int, word: string, part_of_speech: string, pronunciation: string, example_sentence: string}>> $groups */
        $groups = require $coreFile;
        $levelVocabIds = [];

        foreach ($groups as $items) {
            foreach ($items as $item) {
                expect(trim($item['word']))->not->toBeEmpty()
                    ->and(trim($item['part_of_speech']))->not->toBeEmpty()
                    ->and(trim($item['pronunciation']))->not->toBeEmpty()
                    ->and(trim($item['example_sentence']))->not->toBeEmpty();

                $levelVocabIds[] = $item['id'];
                $expectedCoreVocabIds[] = $item['id'];
            }
        }

        foreach (Locale::values() as $locale) {
            $translationFile = "{$dataDir}/{$locale}/level_{$levelId}_vocabulary.php";
            expect(file_exists($translationFile))->toBeTrue();

            /** @var array<int, array{definition: string, example_translation: string}> $translations */
            $translations = require $translationFile;

            expect(array_keys($translations))->toBe($levelVocabIds);

            foreach ($levelVocabIds as $vocabId) {
                $definition = $translations[$vocabId]['definition'];

                expect(trim($definition))->not->toBeEmpty()
                    ->and($definition)->not->toMatch('/[;；()（）,，、\/／・\s]/u')
                    ->and(trim($translations[$vocabId]['example_translation']))->not->toBeEmpty();
            }
        }
    }

    expect($expectedCoreVocabIds)->toHaveCount(7000);
});

test('all supported locales have identical non-empty ui translation domains and keys', function () {
    $langDir = dirname(__DIR__, 2).'/lang';

    $flatten = function (array $items, string $prefix = '') use (&$flatten): array {
        $result = [];

        foreach ($items as $key => $value) {
            $path = $prefix === '' ? (string) $key : "{$prefix}.{$key}";

            if (is_array($value)) {
                $result = array_merge($result, $flatten($value, $path));
            } else {
                $result[$path] = $value;
            }
        }

        return $result;
    };

    $expectedDomains = HandleInertiaRequests::UI_TRANSLATION_DOMAINS;
    sort($expectedDomains);

    $defaultLocale = Locale::default()->value;
    $keysByLocale = [];

    foreach (Locale::values() as $locale) {
        expect(file_exists("{$langDir}/{$locale}/ui.php"))->toBeFalse("{$locale}: legacy ui.php should not exist");

        $uiDir = "{$langDir}/{$locale}/ui";
        expect(is_dir($uiDir))->toBeTrue("{$locale}: ui directory should exist");

        $domainFiles = glob("{$uiDir}/*.php");
        expect($domainFiles)->toBeArray();

        $actualDomains = array_map(
            static fn (string $file): string => pathinfo($file, PATHINFO_FILENAME),
            $domainFiles,
        );
        sort($actualDomains);

        expect($actualDomains)->toBe($expectedDomains, "{$locale}: domain file list mismatch");

        $localeFlattened = [];

        foreach ($expectedDomains as $domain) {
            /** @var array<string, mixed> $translations */
            $translations = require "{$uiDir}/{$domain}.php";
            $flattened = $flatten($translations, $domain);

            foreach ($flattened as $key => $value) {
                expect($value)->toBeString("{$locale}: {$key}")
                    ->and(trim($value))->not->toBeEmpty("{$locale}: {$key}");
            }

            $localeFlattened = array_merge($localeFlattened, $flattened);
        }

        $keys = array_keys($localeFlattened);
        sort($keys);
        $keysByLocale[$locale] = $keys;
    }

    $expectedKeys = $keysByLocale[$defaultLocale];
    expect($expectedKeys)->not->toBeEmpty();

    foreach (Locale::values() as $locale) {
        expect($keysByLocale[$locale])->toBe($expectedKeys);
    }
});
