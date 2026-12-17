<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\SentenceClozeQuestion;
use App\Models\SentenceClozeQuestionTranslation;
use App\Models\Vocabulary;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SentenceClozeQuestion>
 */
class SentenceClozeQuestionFactory extends Factory
{
    protected $model = SentenceClozeQuestion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vocabulary_id' => Vocabulary::factory(),
            'group_id' => null,
            'sequence' => 1,
            'sentence' => 'This is a {{blank}} sentence.',
            'blank_word' => 'test',
            'distractors' => [
                ['vocabulary_id' => 10001, 'word' => 'alpha'],
                ['vocabulary_id' => 10002, 'word' => 'beta'],
                ['vocabulary_id' => 10003, 'word' => 'gamma'],
            ],
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (SentenceClozeQuestion $cloze): void {
            $vocabularyId = $cloze->getAttribute('vocabulary_id');
            if ($cloze->getAttribute('group_id') === null && $vocabularyId !== null) {
                $groupId = Vocabulary::query()
                    ->whereKey($vocabularyId)
                    ->value('group_id');

                if ($groupId !== null) {
                    $cloze->group_id = (int) $groupId;
                }
            }
        });
    }

    public function withTranslation(string $locale, string $translation): static
    {
        return $this->afterCreating(function (SentenceClozeQuestion $cloze) use ($locale, $translation): void {
            SentenceClozeQuestionTranslation::query()->updateOrCreate(
                [
                    'sentence_cloze_question_id' => $cloze->id,
                    'locale' => $locale,
                ],
                [
                    'translation' => $translation,
                ],
            );
        });
    }
}
