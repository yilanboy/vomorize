<?php

declare(strict_types=1);

namespace App\Actions;

use DateTimeZone;

readonly class NormalizeTimeZone
{
    public function handle(mixed $timezone): string
    {
        if (
            is_string($timezone)
            && $timezone !== ''
            && in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
        ) {
            return $timezone;
        }

        return 'UTC';
    }
}
