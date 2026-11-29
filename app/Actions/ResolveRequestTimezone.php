<?php

declare(strict_types=1);

namespace App\Actions;

use DateTimeZone;
use Illuminate\Http\Request;

readonly class ResolveRequestTimezone
{
    public function handle(Request $request): string
    {
        $timezone = $request->cookie('timezone');

        return self::normalize(is_string($timezone) ? $timezone : null);
    }

    public static function normalize(?string $timezone): string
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
