<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\CloudflareCdnService;
use Database\Factories\VocabularyFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\JoinClause;

/**
 * @property int $id
 * @property int $level_id
 * @property int $group_id
 * @property string $word
 * @property string $part_of_speech
 * @property string $pronunciation
 * @property string $example_sentence
 * @property-read string $definition
 * @property-read string $example_translation
 * @property-read string $word_audio_url
 * @property-read string $sentence_audio_url
 * @property-read Collection<int, SentenceClozeQuestion> $sentenceClozeQuestions
 */
class Vocabulary extends Model
{
    /** @use HasFactory<VocabularyFactory> */
    use HasFactory;

    protected $fillable = [
        'level_id',
        'group_id',
        'word',
        'part_of_speech',
        'pronunciation',
        'example_sentence',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'translations',
    ];

    /**
     * @return HasMany<VocabularyTranslation, $this>
     */
    public function translations(): HasMany
    {
        return $this->hasMany(VocabularyTranslation::class);
    }

    /**
     * @return HasOne<VocabularyTranslation, $this>
     */
    public function translation(?string $locale = null): HasOne
    {
        return $this->hasOne(VocabularyTranslation::class)
            ->where('locale', $locale ?? app()->getLocale());
    }

    /**
     * @return Attribute<string, never>
     */
    protected function definition(): Attribute
    {
        return Attribute::get(function (): string {
            $translation = $this->translation;

            return $translation !== null ? $translation->definition : '';
        });
    }

    /**
     * @return Attribute<string, never>
     */
    protected function exampleTranslation(): Attribute
    {
        return Attribute::get(function (): string {
            $translation = $this->translation;

            return $translation !== null ? $translation->example_translation : '';
        });
    }

    /**
     * @return Attribute<string, never>
     */
    protected function wordAudioUrl(): Attribute
    {
        return Attribute::get(fn (): string => $this->audioUrl('word.mp3'));
    }

    /**
     * @return Attribute<string, never>
     */
    protected function sentenceAudioUrl(): Attribute
    {
        return Attribute::get(fn (): string => $this->audioUrl('sentence.mp3'));
    }

    private function audioUrl(string $filename): string
    {
        $cdnUrl = CloudflareCdnService::assetsBaseUrl();

        return "{$cdnUrl}/vocabulary/{$this->id}/{$filename}";
    }

    /**
     * Scope vocabularies belonging to groups unlocked by the user or guest.
     *
     * @param  Builder<Vocabulary>  $query
     * @param  array<int, int>  $guestGroupIds
     */
    #[Scope]
    protected function unlockedFor(Builder $query, ?User $user, array $guestGroupIds = []): void
    {
        if ($user instanceof User) {
            $query->join('learning_progress as lp', static function (JoinClause $join) use ($user): void {
                $join->on('lp.group_id', '=', 'vocabularies.group_id')
                    ->where('lp.user_id', '=', $user->id)
                    ->where('lp.stage', '>', LearningProgress::STAGE_UNSTARTED);
            });

            return;
        }

        if ($guestGroupIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn('vocabularies.group_id', $guestGroupIds);
    }

    /**
     * @return BelongsTo<Level, $this>
     */
    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class);
    }

    /**
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * @return HasMany<SentenceClozeQuestion, $this>
     */
    public function sentenceClozeQuestions(): HasMany
    {
        return $this->hasMany(SentenceClozeQuestion::class);
    }
}
