<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\SentenceClozeQuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\JoinClause;

/**
 * @property int $id
 * @property int $vocabulary_id
 * @property int|null $group_id
 * @property int $sequence
 * @property string $sentence
 * @property string $blank_word
 * @property array<int, array{vocabulary_id: int, word: string}> $distractors
 * @property-read SentenceClozeQuestionTranslation|null $translation
 * @property-read Vocabulary|null $vocabulary
 */
class SentenceClozeQuestion extends Model
{
    /** @use HasFactory<SentenceClozeQuestionFactory> */
    use HasFactory;

    protected $fillable = [
        'vocabulary_id',
        'group_id',
        'sequence',
        'sentence',
        'blank_word',
        'distractors',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'translations',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'distractors' => 'array',
        ];
    }

    /**
     * Scope cloze questions belonging to groups unlocked by the user or guest.
     *
     * @param  Builder<SentenceClozeQuestion>  $query
     * @param  array<int, int>  $guestGroupIds
     */
    #[Scope]
    protected function unlockedFor(Builder $query, ?User $user, array $guestGroupIds = []): void
    {
        if ($user instanceof User) {
            $query->join('learning_progress as lp', static function (JoinClause $join) use ($user): void {
                $join->on('lp.group_id', '=', 'sentence_cloze_questions.group_id')
                    ->where('lp.user_id', '=', $user->id)
                    ->where('lp.stage', '>', LearningProgress::STAGE_UNSTARTED);
            });

            return;
        }

        if ($guestGroupIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn('sentence_cloze_questions.group_id', $guestGroupIds);
    }

    /**
     * @return BelongsTo<Vocabulary, $this>
     */
    public function vocabulary(): BelongsTo
    {
        return $this->belongsTo(Vocabulary::class);
    }

    /**
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * @return HasMany<SentenceClozeQuestionTranslation, $this>
     */
    public function translations(): HasMany
    {
        return $this->hasMany(SentenceClozeQuestionTranslation::class);
    }

    /**
     * @return HasOne<SentenceClozeQuestionTranslation, $this>
     */
    public function translation(?string $locale = null): HasOne
    {
        return $this->hasOne(SentenceClozeQuestionTranslation::class)
            ->where('locale', $locale ?? app()->getLocale());
    }
}
