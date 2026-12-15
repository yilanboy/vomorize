<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Group;
use App\Models\Vocabulary;
use Illuminate\Support\Collection;

readonly class GetGroupVocabularies
{
    /**
     * Retrieve the ordered vocabularies with localized translations for a group.
     *
     * @return Collection<int, Vocabulary>
     */
    public function handle(Group $group): Collection
    {
        $group->loadMissing('vocabularies.translation');

        return $group
            ->vocabularies
            ->sortBy('id')
            ->values();
    }
}
