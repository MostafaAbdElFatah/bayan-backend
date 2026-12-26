<?php

arch('php preset')
    ->preset()
    ->php()
    ->group('architecture');

arch('laravel preset')
    ->preset()
    ->laravel()
    ->group('architecture');

arch('new application files declare strict types')
    ->expect('App')
    ->toUseStrictTypes()
    ->ignoring([
        'App\Actions\Fortify',
        'App\Concerns',
        'App\Enums\RateLimiterType',
        'App\Http\Controllers\Controller',
        'App\Http\Controllers\Settings',
        'App\Http\Middleware',
        'App\Http\Requests\Settings',
        'App\Models\User',
        'App\Providers',
    ])
    ->group('architecture');

arch('controllers stay thin and do not use the DB facade directly')
    ->expect('App\Http\Controllers')
    ->not->toUse('Illuminate\Support\Facades\DB')
    ->group('architecture');

arch('models do not depend on the HTTP layer')
    ->expect('App\Models')
    ->not->toUse('App\Http')
    ->group('architecture');

arch('enums do not depend on upper application layers')
    ->expect('App\Enums')
    ->not->toUse(['App\Http', 'App\Models', 'App\Actions', 'App\Services'])
    ->group('architecture');

arch('actions do not depend on HTTP controllers or requests')
    ->expect('App\Actions')
    ->not->toUse(['App\Http\Controllers', 'App\Http\Requests'])
    ->group('architecture');
