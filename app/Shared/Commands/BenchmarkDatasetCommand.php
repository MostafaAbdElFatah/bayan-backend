<?php

declare(strict_types=1);

namespace App\Shared\Commands;

use App\Shared\Services\EphemeralBenchmarkDatabaseManager;
use App\Shared\Services\KnowledgeBaseLatencyProfiler;
use Illuminate\Console\Command;
use Throwable;

final class BenchmarkDatasetCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'bayan:benchmark
        {--scale=heavy : Dataset preset (heavy=12.6M rows, medium=5.0M rows, light=1.26M rows, micro=12.6K rows)}
        {--questions= : Optional exact question count override (scales all 13 tables proportionally)}
        {--seed=0.42 : Deterministic PostgreSQL PRNG seed between -1.0 and 1.0}
        {--iterations=10 : Timed HTTP requests per scenario}
        {--explain : Print PostgreSQL EXPLAIN (ANALYZE, BUFFERS) plans for slow scenarios}
        {--keep : Keep bayan_benchmark alive after profiling instead of dropping it immediately}
        {--drop : Immediately drop bayan_benchmark and reclaim disk space without running benchmarks}';

    /**
     * @var string
     */
    protected $description = 'Provision an isolated bayan_benchmark PostgreSQL database with deterministic millions of rows, measure full-stack response latency, and reclaim disk space immediately';

    public function handle(
        EphemeralBenchmarkDatabaseManager $databaseManager,
        KnowledgeBaseLatencyProfiler $latencyProfiler,
    ): int {
        if ((bool) $this->option('drop')) {
            return $this->handleDropOnly($databaseManager);
        }

        $scale = (string) $this->option('scale');
        $seed = (float) $this->option('seed');
        $iterations = max(1, (int) $this->option('iterations'));
        $keepDatabase = (bool) $this->option('keep');
        $captureExplain = (bool) $this->option('explain');
        $questionsOption = $this->option('questions');
        $customQuestions = $questionsOption !== null && $questionsOption !== ''
            ? (int) $questionsOption
            : null;

        try {
            $preset = $databaseManager->resolvePreset($scale, $customQuestions);
            $freeGb = $databaseManager->assertPreFlightSafety($preset['min_free_gb']);
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Starting ephemeral PostgreSQL benchmark on [%s] (scale=%s, seed=%.2f, free_disk=%.2f GB)',
            EphemeralBenchmarkDatabaseManager::BENCHMARK_DATABASE,
            $scale,
            $seed,
            $freeGb,
        ));

        $shouldDropInFinally = ! $keepDatabase;

        try {
            $summary = $databaseManager->provisionAndPopulate(
                scale: $scale,
                seed: $seed,
                customQuestions: $customQuestions,
                onProgress: function (string $stepMessage): void {
                    $this->line("  <fg=gray>→</> {$stepMessage}");
                },
            );

            $this->newLine();
            $this->components->info(sprintf(
                'Populated %s total rows (%s on disk) — provision: %.0f ms | bulk SQL: %.0f ms | GIN + ANALYZE: %.0f ms',
                number_format($summary['total_rows']),
                $summary['database_size_pretty'],
                $summary['provision_ms'],
                $summary['bulk_insert_ms'],
                $summary['index_analyze_ms'],
            ));

            $countRows = [];
            foreach ($summary['table_counts'] as $table => $count) {
                $countRows[] = [$table, number_format($count)];
            }
            $this->table(['Table', 'Rows'], $countRows);

            $this->components->info(sprintf(
                'Running %d timed HTTP iterations across 9 full-stack scenarios...',
                $iterations,
            ));

            $results = $latencyProfiler->profile(
                context: $summary['sample_context'],
                iterations: $iterations,
                captureExplain: $captureExplain,
            );

            $this->renderLatencyTable($results);

            if ($captureExplain) {
                $this->renderExplainPlans($results);
            }

            if ($keepDatabase) {
                $databaseManager->restoreOriginalConnection();
                $this->components->warn(sprintf(
                    'Kept [%s] alive (%s). Reclaim disk space anytime via: php artisan bayan:benchmark --drop',
                    EphemeralBenchmarkDatabaseManager::BENCHMARK_DATABASE,
                    $summary['database_size_pretty'],
                ));
            }

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $shouldDropInFinally = true;
            $this->components->error('Benchmark failed: '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            if ($shouldDropInFinally) {
                try {
                    $dropped = $databaseManager->dropBenchmarkDatabase();
                    if ($dropped) {
                        $this->components->info(sprintf(
                            'Dropped [%s] with WITH (FORCE) — 100%% of ephemeral disk space reclaimed.',
                            EphemeralBenchmarkDatabaseManager::BENCHMARK_DATABASE,
                        ));
                    }
                } catch (Throwable $cleanupException) {
                    $this->components->warn('Cleanup warning: '.$cleanupException->getMessage());
                }
            }
        }
    }

    private function handleDropOnly(EphemeralBenchmarkDatabaseManager $databaseManager): int
    {
        try {
            if (app()->isProduction()) {
                $this->components->error('Refusing to drop benchmark database in production.');

                return self::FAILURE;
            }

            $existed = $databaseManager->dropBenchmarkDatabase();

            if ($existed) {
                $this->components->info(sprintf(
                    'Dropped [%s] and reclaimed its disk space.',
                    EphemeralBenchmarkDatabaseManager::BENCHMARK_DATABASE,
                ));
            } else {
                $this->components->info(sprintf(
                    'Database [%s] does not exist — nothing to drop.',
                    EphemeralBenchmarkDatabaseManager::BENCHMARK_DATABASE,
                ));
            }

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * @param  list<array{
     *     key: string,
     *     label: string,
     *     uri: string,
     *     status: int,
     *     queries: int,
     *     p50_ms: float,
     *     p95_ms: float,
     *     p99_ms: float,
     *     mean_ms: float,
     *     max_ms: float,
     *     slowest_sql: string|null,
     *     slowest_sql_ms: float,
     *     explain_plan: list<string>,
     * }>  $results
     */
    private function renderLatencyTable(array $results): void
    {
        $rows = [];

        foreach ($results as $result) {
            $rows[] = [
                $result['label'],
                (string) $result['status'],
                (string) $result['queries'],
                number_format($result['p50_ms'], 2).' ms',
                number_format($result['p95_ms'], 2).' ms',
                number_format($result['p99_ms'], 2).' ms',
                number_format($result['mean_ms'], 2).' ms',
                number_format($result['max_ms'], 2).' ms',
            ];
        }

        $this->table(
            ['Scenario', 'HTTP', 'Queries', 'p50', 'p95', 'p99', 'Mean', 'Max'],
            $rows,
        );
    }

    /**
     * @param  list<array{
     *     key: string,
     *     label: string,
     *     uri: string,
     *     status: int,
     *     queries: int,
     *     p50_ms: float,
     *     p95_ms: float,
     *     p99_ms: float,
     *     mean_ms: float,
     *     max_ms: float,
     *     slowest_sql: string|null,
     *     slowest_sql_ms: float,
     *     explain_plan: list<string>,
     * }>  $results
     */
    private function renderExplainPlans(array $results): void
    {
        foreach ($results as $result) {
            if ($result['explain_plan'] === []) {
                continue;
            }

            $this->newLine();
            $this->components->warn(sprintf(
                'EXPLAIN (ANALYZE, BUFFERS) — %s (p95=%.2f ms, slowest SQL=%.2f ms):',
                $result['label'],
                $result['p95_ms'],
                $result['slowest_sql_ms'],
            ));

            if ($result['slowest_sql'] !== null) {
                $this->line('  SQL: '.$result['slowest_sql']);
            }

            foreach ($result['explain_plan'] as $planLine) {
                $this->line('  '.$planLine);
            }
        }
    }
}
