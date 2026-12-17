<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\VocabularyData;
use App\Models\Group;
use App\Models\Vocabulary;
use Illuminate\Support\Facades\Cache;

readonly class GetGroupVocabularies
{
    private const int CACHE_TTL_SECONDS = 86400;

    /**
     * Retrieve the ordered vocabularies with localized translations for a group.
     * Caches plain arrays (never Eloquent/DTO objects) for compatibility with serializable_classes=false.
     *
     * @return array<int, VocabularyData>
     */
    public function handle(Group $group): array
    {
        $locale = app()->getLocale();
        $cacheKey = Group::vocabulariesCacheKey($group->id, $locale);

        /** @var array<int, array<string, mixed>>|null $cached */
        $cached = Cache::get($cacheKey);

        if (is_array($cached) && $cached !== []) {
            return array_map(
                static fn (array $item): VocabularyData => VocabularyData::fromArray($item),
                $cached,
            );
        }

        $vocabularies = Vocabulary::query()
            ->with('translation')
            ->where('group_id', $group->id)
            ->orderBy('id')
            ->get();

        if ($vocabularies->isEmpty()) {
            return [];
        }

        $items = $vocabularies
            ->map(static fn (Vocabulary $vocabulary): VocabularyData => VocabularyData::fromModel($vocabulary))
            ->values()
            ->all();

        $rows = array_map(
            static fn (VocabularyData $item): array => $item->toArray(),
            $items,
        );

        Cache::put($cacheKey, $rows, self::CACHE_TTL_SECONDS);

        return $items;
    }
}
