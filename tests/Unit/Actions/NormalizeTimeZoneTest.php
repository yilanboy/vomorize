<?php

declare(strict_types=1);

use App\Actions\NormalizeTimeZone;

beforeEach(function () {
    $this->action = new NormalizeTimeZone;
});

test('returns valid IANA timezones unchanged', function (string $timezone) {
    expect($this->action->handle($timezone))->toBe($timezone);
})->with([
    'UTC' => ['UTC'],
    'Asia/Taipei' => ['Asia/Taipei'],
    'America/New_York' => ['America/New_York'],
    'legacy alias' => ['Asia/Chongqing'],
]);

test('falls back to UTC for invalid, empty, null, or non-string values', function (mixed $timezone) {
    expect($this->action->handle($timezone))->toBe('UTC');
})->with([
    'null' => [null],
    'empty string' => [''],
    'whitespace' => ['   '],
    'invalid identifier' => ['Invalid/Timezone'],
    'array cookie value' => [['Asia/Taipei']],
    'integer' => [123],
]);
