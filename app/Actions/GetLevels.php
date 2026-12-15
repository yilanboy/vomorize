<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Level;
use Illuminate\Database\Eloquent\Collection;

readonly class GetLevels
{
    /**
     * @return Collection<int, Level>
     */
    public function handle(): Collection
    {
        return Level::query()
            ->with('translation')
            ->withCount(['vocabularies', 'groups'])
            ->orderBy('id', 'asc')
            ->get(['id']);
    }
}
