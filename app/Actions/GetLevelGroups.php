<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Group;
use App\Models\Level;
use Illuminate\Database\Eloquent\Collection;

readonly class GetLevelGroups
{
    /**
     * @return Collection<int, Group>
     */
    public function handle(Level $level): Collection
    {
        return $level->groups()
            ->orderBy('sequence', 'asc')
            ->get(['id', 'sequence']);
    }
}
