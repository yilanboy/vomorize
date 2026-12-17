<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\GroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Group extends Model
{
    public const int VOCABULARY_PER_GROUP = 10;

    /** @use HasFactory<GroupFactory> */
    use HasFactory;

    protected $fillable = [
        'level_id',
        'sequence',
    ];

    /**
     * @return BelongsTo<Level, $this>
     */
    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class);
    }

    /**
     * @return HasMany<Vocabulary, $this>
     */
    public function vocabularies(): HasMany
    {
        return $this->hasMany(Vocabulary::class);
    }

    /**
     * @return HasMany<LearningProgress, $this>
     */
    public function learningProgress(): HasMany
    {
        return $this->hasMany(LearningProgress::class);
    }

    public static function vocabulariesCacheKey(int $groupId, string $locale): string
    {
        return "group_vocabularies:v1:{$groupId}:{$locale}";
    }

    /**
     * Format the localized display title for this group.
     */
    public function displayTitle(): string
    {
        $levelName = $this->relationLoaded('level') && $this->level !== null
            ? $this->level->name
            : (string) __('ui/learning.levels.level_badge', ['id' => $this->level_id]);

        return (string) __('ui/learning.group.title', [
            'level_name' => $levelName,
            'level_id' => $this->level_id,
            'sequence' => $this->sequence,
        ]);
    }
}
