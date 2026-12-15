<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Level;

readonly class GetLevelDetail
{
    public function handle(Level $level): Level
    {
        $level->loadMissing('translation');
        $level->loadCount(['vocabularies', 'groups']);

        return $level;
    }
}
