<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\SentenceClozeQuestion;
use App\Models\SentenceClozeQuestionTranslation;
use App\Models\Vocabulary;
use Illuminate\Database\Seeder;
use RuntimeException;

class SentenceClozeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $timestamp = now()->toDateTimeString();

        for ($levelId = 1; $levelId <= 7; $levelId++) {
            $this->seedLevel($levelId, $timestamp);
            gc_collect_cycles();
        }

        $this->seedOverrideTranslations($timestamp);
    }

    private function seedLevel(int $levelId, string $timestamp): void
    {
        $file = database_path("data/level_{$levelId}_sentence_cloze.php");

        if (! file_exists($file)) {
            throw new RuntimeException("Missing sentence cloze data file: {$file}");
        }

        /** @var array<int, int> $groupIdsByVocabId */
        $groupIdsByVocabId = Vocabulary::query()
            ->where('level_id', $levelId)
            ->pluck('group_id', 'id')
            ->map(static fn (mixed $groupId): int => (int) $groupId)
            ->all();

        /**
         * @var array<string, array<int, array{
         *     vocabulary_id: int,
         *     sentence: string,
         *     blank_word: string,
         *     distractors: array<int, array{vocabulary_id: int, word: string}>
         * }>> $levelQuestions
         */
        $levelQuestions = require $file;

        foreach ($levelQuestions as $items) {
            $rows = [];

            foreach ($items as $item) {
                $vocabId = $item['vocabulary_id'];
                if (! isset($groupIdsByVocabId[$vocabId])) {
                    throw new RuntimeException("Missing vocabulary [{$vocabId}] in level [{$levelId}] when seeding sentence cloze.");
                }

                $rows[] = [
                    'vocabulary_id' => $vocabId,
                    'group_id' => $groupIdsByVocabId[$vocabId],
                    'sequence' => 1,
                    'sentence' => $item['sentence'],
                    'blank_word' => $item['blank_word'],
                    'distractors' => json_encode($item['distractors'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            }

            if ($rows !== []) {
                SentenceClozeQuestion::upsert(
                    $rows,
                    uniqueBy: ['vocabulary_id', 'sequence'],
                    update: ['group_id', 'sentence', 'blank_word', 'distractors', 'updated_at'],
                );
            }
        }
    }

    private function seedOverrideTranslations(string $timestamp): void
    {
        $file = database_path('data/sentence_cloze_translations.php');

        if (! file_exists($file)) {
            return;
        }

        /** @var array<int, array<string, string>> $overridesByVocabId */
        $overridesByVocabId = require $file;

        if ($overridesByVocabId === []) {
            return;
        }

        /** @var array<int, int> $questionIdsByVocabId */
        $questionIdsByVocabId = SentenceClozeQuestion::query()
            ->whereIn('vocabulary_id', array_keys($overridesByVocabId))
            ->where('sequence', 1)
            ->pluck('id', 'vocabulary_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $rows = [];

        foreach ($overridesByVocabId as $vocabId => $translations) {
            if (! isset($questionIdsByVocabId[$vocabId])) {
                continue;
            }

            $questionId = $questionIdsByVocabId[$vocabId];

            foreach ($translations as $locale => $translation) {
                $rows[] = [
                    'sentence_cloze_question_id' => $questionId,
                    'locale' => $locale,
                    'translation' => $translation,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            SentenceClozeQuestionTranslation::upsert(
                $chunk,
                uniqueBy: ['sentence_cloze_question_id', 'locale'],
                update: ['translation', 'updated_at'],
            );
        }
    }
}
