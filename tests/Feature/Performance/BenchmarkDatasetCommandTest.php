<?php

declare(strict_types=1);

use App\Shared\Services\EphemeralBenchmarkDatabaseManager;
use Illuminate\Support\Facades\DB;

describe('bayan:benchmark ephemeral PostgreSQL lifecycle and safety guards', function (): void {
    it('rejects benchmark execution when the active database driver is not pgsql', function (): void {
        config()->set('database.default', 'sqlite');

        $this->artisan('bayan:benchmark', ['--scale' => 'micro'])
            ->expectsOutputToContain('pgsql')
            ->assertFailed();
    });

    it('rejects benchmark execution when the primary pgsql database is already named bayan_benchmark', function (): void {
        $originalDefault = (string) config('database.default');
        $originalPgsqlDb = (string) config('database.connections.pgsql.database');

        try {
            config()->set('database.default', 'pgsql');
            config()->set(
                'database.connections.pgsql.database',
                EphemeralBenchmarkDatabaseManager::BENCHMARK_DATABASE,
            );

            $this->artisan('bayan:benchmark', ['--scale' => 'micro'])
                ->expectsOutputToContain(EphemeralBenchmarkDatabaseManager::BENCHMARK_DATABASE)
                ->assertFailed();
        } finally {
            config()->set('database.connections.pgsql.database', $originalPgsqlDb);
            config()->set('database.default', $originalDefault);
        }
    });

    it('rejects unsupported scale presets and custom question counts below eight', function (): void {
        $this->artisan('bayan:benchmark', ['--scale' => 'colossal'])
            ->expectsOutputToContain('Unsupported benchmark scale')
            ->assertFailed();

        $this->artisan('bayan:benchmark', ['--scale' => 'micro', '--questions' => '4'])
            ->expectsOutputToContain('at least 8')
            ->assertFailed();
    });

    it('provisions bayan_benchmark, profiles all 9 endpoints on a deterministic micro dataset, and drops bayan_benchmark cleanly', function (): void {
        $originalDefault = (string) config('database.default');
        $originalPgsqlDb = (string) config('database.connections.pgsql.database');

        if ($originalPgsqlDb === '' || $originalPgsqlDb === ':memory:') {
            config()->set('database.connections.pgsql.database', 'bayan');
            DB::purge('pgsql');
        }

        try {
            $pgsqlConnection = DB::connection('pgsql');
            $pgsqlConnection->getPdo();
        } catch (Throwable) {
            config()->set('database.connections.pgsql.database', $originalPgsqlDb);
            DB::purge('pgsql');
            $this->markTestSkipped('Local PostgreSQL server is not reachable in this environment.');
        }

        $primaryQuestionCountBefore = (int) DB::connection('pgsql')->table('questions')->count();

        try {
            config()->set('database.default', 'pgsql');

            $this->artisan('bayan:benchmark', [
                '--scale' => 'micro',
                '--seed' => '0.42',
                '--iterations' => '1',
            ])
                ->expectsOutputToContain('Public Browse (Page 1, Newest)')
                ->expectsOutputToContain('Moderation Queue — Language-Filtered (9 Morphs)')
                ->expectsOutputToContain('reclaimed')
                ->assertSuccessful();

            $existsAfter = DB::connection('pgsql')->selectOne(
                'SELECT EXISTS(SELECT 1 FROM pg_database WHERE datname = ?) AS exists',
                [EphemeralBenchmarkDatabaseManager::BENCHMARK_DATABASE],
            );
            $primaryQuestionCountAfter = (int) DB::connection('pgsql')->table('questions')->count();

            expect((bool) $existsAfter->exists)->toBeFalse();
            expect($primaryQuestionCountAfter)->toBe($primaryQuestionCountBefore);
        } finally {
            config()->set('database.connections.pgsql.database', $originalPgsqlDb);
            config()->set('database.default', $originalDefault);
            DB::purge('bayan_benchmark');
            DB::purge('pgsql');
        }
    });
});
