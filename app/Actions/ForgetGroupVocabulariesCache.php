<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\Locale;
use App\Models\Group;
use Illuminate\Support\Facades\Cache;

readonly class ForgetGroupVocabulariesCache
{
    /**
     * Invalidate the cached vocabulary list for a group across all locales.
     */
    public function handle(int $groupId): void
    {
        foreach (Locale::values() as $locale) {
            Cache::forget(Group::vocabulariesCacheKey($groupId, $locale));
        }
    }
}
