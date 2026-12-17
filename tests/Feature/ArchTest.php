<?php

declare(strict_types=1);

arch()->preset()->security();

arch()->preset()->laravel();

arch('app')
    ->expect('App')
    ->toUseStrictTypes()
    ->not->toUse(['die', 'dd', 'dump']);

arch('actions')
    ->expect('App\Actions')
    ->toBeClasses()
    ->toHaveMethod('handle')
    ->ignoring('App\Actions\Fortify');

arch('data')
    ->expect('App\Data')
    ->toBeClasses()
    ->toBeReadonly();
