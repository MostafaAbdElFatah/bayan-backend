<?php

declare(strict_types=1);

namespace App\Shared\Services;

use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Measure end-to-end HTTP response latency (`p50`, `p95`, `p99`, `mean`, `max`), SQL query counts,
 * and optional PostgreSQL `EXPLAIN (ANALYZE, BUFFERS)` plans across public, engagement, and moderation endpoints.
 *
 * @phpstan-type ScenarioContext array{
 *     arabic_language_id: int,
 *     english_language_id: int,
 *     sample_question_id: int,
 *     sample_category_slug: string,
 *     sample_tag_slug: string,
 *     admin_user_id: int,
 *     contributor_user_id: int,
 * }
 * @phpstan-type ScenarioResult array{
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
 * }
 */
final class KnowledgeBaseLatencyProfiler
{
    public function __construct(
        private readonly HttpKernel $httpKernel,
        private readonly DatabaseManager $databaseManager,
        private readonly AuthFactory $authFactory,
    ) {}

    /**
     * Execute warm-up and timed HTTP benchmark iterations across all 9 full-stack scenarios.
     *
     * @param  ScenarioContext  $context
     * @return list<ScenarioResult>
     */
    public function profile(
        array $context,
        int $iterations = 10,
        bool $captureExplain = false,
        float $explainThresholdMs = 40.0,
    ): array {
        $effectiveIterations = max(1, min(100, $iterations));
        $scenarios = $this->buildScenarios($context);
        $results = [];
        $ipCounter = 1;

        foreach ($scenarios as $scenario) {
            // 1. Diagnostic & warm-up pass (captures query count and slowest query without polluting hrtime samples).
            $diagnostic = $this->dispatchDiagnosticPass(
                uri: $scenario['uri'],
                actingUserId: $scenario['user_id'],
                syntheticIp: $this->nextSyntheticIp($ipCounter++),
            );

            /** @var list<float> $durationsMs */
            $durationsMs = [];

            for ($i = 0; $i < $effectiveIterations; $i++) {
                $uris = $scenario['uris'];
                $targetUri = $uris[$i % count($uris)];
                $syntheticIp = $this->nextSyntheticIp($ipCounter++);

                $durationsMs[] = $this->dispatchTimedPass(
                    uri: $targetUri,
                    actingUserId: $scenario['user_id'],
                    syntheticIp: $syntheticIp,
                );
            }

            sort($durationsMs);

            $p50 = $this->percentile($durationsMs, 0.50);
            $p95 = $this->percentile($durationsMs, 0.95);
            $p99 = $this->percentile($durationsMs, 0.99);
            $mean = array_sum($durationsMs) / count($durationsMs);
            $max = $durationsMs[count($durationsMs) - 1];

            $explainPlan = [];
            if (
                $captureExplain
                && $diagnostic['slowest_sql'] !== null
                && ($p95 >= $explainThresholdMs || $diagnostic['slowest_sql_ms'] >= $explainThresholdMs)
            ) {
                $explainPlan = $this->runPostgresExplain(
                    $diagnostic['slowest_sql'],
                    $diagnostic['slowest_bindings'],
                );
            }

            $results[] = [
                'key' => $scenario['key'],
                'label' => $scenario['label'],
                'uri' => $scenario['uri'],
                'status' => $diagnostic['status'],
                'queries' => $diagnostic['queries'],
                'p50_ms' => round($p50, 2),
                'p95_ms' => round($p95, 2),
                'p99_ms' => round($p99, 2),
                'mean_ms' => round($mean, 2),
                'max_ms' => round($max, 2),
                'slowest_sql' => $diagnostic['slowest_sql'],
                'slowest_sql_ms' => round($diagnostic['slowest_sql_ms'], 2),
                'explain_plan' => $explainPlan,
            ];
        }

        return $results;
    }

    /**
     * @param  ScenarioContext  $context
     * @return list<array{
     *     key: string,
     *     label: string,
     *     uri: string,
     *     uris: list<string>,
     *     user_id: int|null,
     * }>
     */
    private function buildScenarios(array $context): array
    {
        $categorySlug = urlencode($context['sample_category_slug']);
        $tagSlug = urlencode($context['sample_tag_slug']);
        $questionId = $context['sample_question_id'];

        return [
            [
                'key' => 'browse_page_1',
                'label' => 'Public Browse (Page 1, Newest)',
                'uri' => '/api/v1/questions?lang=ar&per_page=15',
                'uris' => [
                    '/api/v1/questions?lang=ar&per_page=15',
                    '/api/v1/questions?lang=en&per_page=15',
                ],
                'user_id' => null,
            ],
            [
                'key' => 'browse_deep_page',
                'label' => 'Public Browse (Deep Offset Page 500)',
                'uri' => '/api/v1/questions?lang=ar&per_page=15&page=500',
                'uris' => [
                    '/api/v1/questions?lang=ar&per_page=15&page=500',
                ],
                'user_id' => null,
            ],
            [
                'key' => 'search_4vec_rare',
                'label' => '4-Vector GIN Search (Rare 0.05% Token)',
                'uri' => '/api/v1/search?lang=ar&q='.urlencode('الزمكانية'),
                'uris' => [
                    '/api/v1/search?lang=ar&q='.urlencode('الزمكانية'),
                    '/api/v1/search?lang=en&q=spatiotemporal',
                    '/api/v1/search?lang=ar&q='.urlencode('حتمية السببية'),
                ],
                'user_id' => null,
            ],
            [
                'key' => 'search_4vec_broad',
                'label' => '4-Vector GIN Search (Broad 5% Token + Rank)',
                'uri' => '/api/v1/search?lang=ar&q='.urlencode('برهاني'),
                'uris' => [
                    '/api/v1/search?lang=ar&q='.urlencode('برهاني'),
                    '/api/v1/search?lang=en&q=epistemic',
                ],
                'user_id' => null,
            ],
            [
                'key' => 'search_filtered_taxonomy',
                'label' => '4-Vector Search + Category & Tag Filters',
                'uri' => '/api/v1/search?lang=ar&q='.urlencode('الاستقراء')."&category={$categorySlug}&tag={$tagSlug}",
                'uris' => [
                    '/api/v1/search?lang=ar&q='.urlencode('الاستقراء')."&category={$categorySlug}&tag={$tagSlug}",
                    "/api/v1/search?lang=en&q=inductive&category={$categorySlug}&tag={$tagSlug}",
                ],
                'user_id' => null,
            ],
            [
                'key' => 'question_detail_full',
                'label' => 'Question Detail Graph (Answers + Steps + Comments)',
                'uri' => "/api/v1/questions/{$questionId}?lang=ar",
                'uris' => [
                    "/api/v1/questions/{$questionId}?lang=ar",
                    '/api/v1/questions/'.max(1, $questionId + 4).'?lang=en',
                ],
                'user_id' => null,
            ],
            [
                'key' => 'moderation_versions',
                'label' => 'Moderation Queue — Pending Versions',
                'uri' => '/api/v1/admin/moderation/versions?per_page=20',
                'uris' => [
                    '/api/v1/admin/moderation/versions?per_page=20',
                ],
                'user_id' => $context['admin_user_id'],
            ],
            [
                'key' => 'moderation_versions_lang',
                'label' => 'Moderation Queue — Language-Filtered (9 Morphs)',
                'uri' => '/api/v1/admin/moderation/versions?per_page=20&language=ar',
                'uris' => [
                    '/api/v1/admin/moderation/versions?per_page=20&language=ar',
                ],
                'user_id' => $context['admin_user_id'],
            ],
            [
                'key' => 'contributor_submissions',
                'label' => 'Contributor Submissions + Reviewer Feedback',
                'uri' => '/api/v1/me/submissions?lang=ar',
                'uris' => [
                    '/api/v1/me/submissions?lang=ar',
                ],
                'user_id' => $context['contributor_user_id'],
            ],
        ];
    }

    /**
     * @return array{
     *     status: int,
     *     queries: int,
     *     slowest_sql: string|null,
     *     slowest_bindings: array<int, mixed>,
     *     slowest_sql_ms: float,
     * }
     */
    private function dispatchDiagnosticPass(string $uri, ?int $actingUserId, string $syntheticIp): array
    {
        $connection = $this->databaseManager->connection();
        $this->authenticateOptionalActor($actingUserId);

        $connection->enableQueryLog();
        $connection->flushQueryLog();

        $request = $this->makeJsonGetRequest($uri, $syntheticIp);
        $response = $this->httpKernel->handle($request);
        $status = $response->getStatusCode();
        $this->httpKernel->terminate($request, $response);

        /** @var list<array{query: string, bindings: array<int, mixed>, time: float|null}> $queryLog */
        $queryLog = $connection->getQueryLog();
        $connection->flushQueryLog();
        $connection->disableQueryLog();
        $this->resetAuthGuards();

        if ($status !== 200) {
            throw new RuntimeException(sprintf(
                'Benchmark endpoint [%s] returned unexpected HTTP %d: %s',
                $uri,
                $status,
                substr((string) $response->getContent(), 0, 300),
            ));
        }

        $slowestSql = null;
        /** @var array<int, mixed> $slowestBindings */
        $slowestBindings = [];
        $slowestTimeMs = 0.0;

        foreach ($queryLog as $entry) {
            $queryTime = (float) ($entry['time'] ?? 0.0);
            if ($queryTime >= $slowestTimeMs && str_starts_with(ltrim($entry['query']), 'select')) {
                $slowestTimeMs = $queryTime;
                $slowestSql = $entry['query'];
                $slowestBindings = $entry['bindings'];
            }
        }

        return [
            'status' => $status,
            'queries' => count($queryLog),
            'slowest_sql' => $slowestSql,
            'slowest_bindings' => $slowestBindings,
            'slowest_sql_ms' => $slowestTimeMs,
        ];
    }

    private function dispatchTimedPass(string $uri, ?int $actingUserId, string $syntheticIp): float
    {
        $this->authenticateOptionalActor($actingUserId);
        $request = $this->makeJsonGetRequest($uri, $syntheticIp);

        $startNs = hrtime(true);
        $response = $this->httpKernel->handle($request);
        $elapsedMs = (hrtime(true) - $startNs) / 1_000_000;

        $status = $response->getStatusCode();
        $this->httpKernel->terminate($request, $response);
        $this->resetAuthGuards();

        if ($status !== 200) {
            throw new RuntimeException(sprintf(
                'Timed benchmark request [%s] failed with HTTP %d.',
                $uri,
                $status,
            ));
        }

        return $elapsedMs;
    }

    private function authenticateOptionalActor(?int $userId): void
    {
        $this->resetAuthGuards();

        if ($userId === null) {
            return;
        }

        $guard = $this->authFactory->guard('web');

        if (! $guard instanceof StatefulGuard) {
            return;
        }

        $user = $guard->getProvider()->retrieveById($userId);

        if ($user !== null) {
            $guard->setUser($user);
            $this->authFactory->shouldUse('web');
        }
    }

    private function resetAuthGuards(): void
    {
        if (method_exists($this->authFactory, 'forgetGuards')) {
            $this->authFactory->forgetGuards();
        }
    }

    private function makeJsonGetRequest(string $uri, string $syntheticIp): Request
    {
        return Request::create(
            uri: $uri,
            method: 'GET',
            server: [
                'HTTP_ACCEPT' => 'application/json',
                'REMOTE_ADDR' => $syntheticIp,
            ],
        );
    }

    private function nextSyntheticIp(int $sequence): string
    {
        $octet2 = 1 + (intdiv($sequence, 62_500) % 250);
        $octet3 = 1 + (intdiv($sequence, 250) % 250);
        $octet4 = 1 + ($sequence % 250);

        return "10.{$octet2}.{$octet3}.{$octet4}";
    }

    /**
     * @param  non-empty-list<float>  $sortedSamples
     */
    private function percentile(array $sortedSamples, float $quantile): float
    {
        $count = count($sortedSamples);
        $index = (int) ceil($count * $quantile) - 1;
        $clampedIndex = max(0, min($count - 1, $index));

        return $sortedSamples[$clampedIndex];
    }

    /**
     * @param  array<int, mixed>  $bindings
     * @return list<string>
     */
    private function runPostgresExplain(string $sql, array $bindings): array
    {
        $connection = $this->databaseManager->connection();

        if ($connection->getDriverName() !== 'pgsql') {
            return [];
        }

        $rows = $connection->select(
            "EXPLAIN (ANALYZE, BUFFERS, FORMAT TEXT) {$sql}",
            $bindings,
        );

        $lines = [];

        foreach ($rows as $row) {
            $values = array_values((array) $row);
            if (isset($values[0]) && is_scalar($values[0])) {
                $lines[] = (string) $values[0];
            }
        }

        return $lines;
    }
}
