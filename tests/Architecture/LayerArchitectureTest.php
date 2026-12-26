<?php

arch('php preset')
    ->preset()
    ->php()
    ->group('architecture');

// Replaced with explicit Feature-Based rules in T025 (research.md Decision 5).
arch('laravel preset')
    ->preset()
    ->laravel()
    ->ignoring(['App\Shared'])
    ->group('architecture');

arch('new application files declare strict types')
    ->expect('App')
    ->toUseStrictTypes()
    ->ignoring([
        'App\Actions\Fortify',
        'App\Concerns',
        'App\Http\Controllers\Settings',
        'App\Http\Requests\Settings',
        'App\Models\User',
        'App\Providers',
    ])
    ->group('architecture');

arch('shared layer does not depend on features')
    ->expect('App\Shared')
    ->not->toUse('App\Features')
    ->group('architecture');

arch('controllers stay thin and do not use the DB facade directly')
    ->expect('App\Http\Controllers')
    ->not->toUse('Illuminate\Support\Facades\DB')
    ->group('architecture');

arch('models do not depend on the HTTP layer')
    ->expect('App\Models')
    ->not->toUse('App\Http')
    ->group('architecture');

// RoleName and PermissionName are ratified baseline RBAC catalogs pending 001-bayan-qa-mvp T042+ consumers.
arch('enums do not depend on upper application layers')
    ->expect('App\Shared\Enums')
    ->not->toUse(['App\Http', 'App\Models', 'App\Actions', 'App\Services', 'App\Features'])
    ->group('architecture');

arch('actions do not depend on HTTP controllers or requests')
    ->expect('App\Actions')
    ->not->toUse(['App\Http\Controllers', 'App\Http\Requests'])
    ->group('architecture');
