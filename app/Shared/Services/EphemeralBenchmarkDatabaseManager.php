<?php

declare(strict_types=1);

namespace App\Shared\Services;

use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use App\Shared\Localization\AvailableLanguageProvider;
use Closure;
use Database\Seeders\ExtendedTaxonomySeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RichCommunityUsersSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Laravel\Telescope\Telescope;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Provision, bulk-populate, index, analyze, and tear down the isolated `bayan_benchmark` PostgreSQL database.
 *
 * @phpstan-type ScalePreset array{
 *     questions: int,
 *     extra_users: int,
 *     min_free_gb: float,
 * }
 * @phpstan-type DatasetSummary array{
 *     database: string,
 *     scale: string,
 *     seed: float,
 *     provision_ms: float,
 *     bulk_insert_ms: float,
 *     index_analyze_ms: float,
 *     total_rows: int,
 *     database_size_pretty: string,
 *     table_counts: array<string, int>,
 *     sample_context: array{
 *         arabic_language_id: int,
 *         english_language_id: int,
 *         sample_question_id: int,
 *         sample_category_slug: string,
 *         sample_tag_slug: string,
 *         admin_user_id: int,
 *         contributor_user_id: int,
 *     },
 * }
 */
final class EphemeralBenchmarkDatabaseManager
{
    public const string BENCHMARK_DATABASE = 'bayan_benchmark';

    private const string ADMIN_CONNECTION = 'bayan_benchmark_admin';

    private const string BENCHMARK_CONNECTION = 'bayan_benchmark';

    private const int CATEGORY_TYPE_QUESTION = 1;

    private const int METHODOLOGY_TYPES_COUNT = 7;

    private const int BATCH_SIZE = 250_000;

    private const string STATIC_PASSWORD_HASH = '$2y$04$bayanbenchmarkstaticpwdhash00000000000000000000000000';

    /**
     * @var array<string, ScalePreset>
     */
    private const array SCALE_PRESETS = [
        'heavy' => [
            'questions' => 1_000_000,
            'extra_users' => 10_000,
            'min_free_gb' => 7.0,
        ],
        'medium' => [
            'questions' => 400_000,
            'extra_users' => 5_000,
            'min_free_gb' => 3.0,
        ],
        'light' => [
            'questions' => 100_000,
            'extra_users' => 2_000,
            'min_free_gb' => 1.0,
        ],
        'micro' => [
            'questions' => 400,
            'extra_users' => 40,
            'min_free_gb' => 0.2,
        ],
    ];

    /**
     * @var list<string>
     */
    private const array GIN_INDEX_DROPS = [
        'DROP INDEX IF EXISTS category_translations_search_gin_idx',
        'DROP INDEX IF EXISTS tag_translations_search_gin_idx',
        'DROP INDEX IF EXISTS answer_translations_search_gin_idx',
        'DROP INDEX IF EXISTS question_translations_search_gin_idx',
    ];

    /**
     * @var list<string>
     */
    private const array GIN_INDEX_CREATES = [
        "CREATE INDEX IF NOT EXISTS question_translations_search_gin_idx ON question_translations USING GIN (to_tsvector('simple', coalesce(title, '') || ' ' || coalesce(body, '')))",
        "CREATE INDEX IF NOT EXISTS answer_translations_search_gin_idx ON answer_translations USING GIN (to_tsvector('simple', coalesce(short_answer, '') || ' ' || coalesce(detailed_answer, '')))",
        "CREATE INDEX IF NOT EXISTS tag_translations_search_gin_idx ON tag_translations USING GIN (to_tsvector('simple', coalesce(name, '')))",
        "CREATE INDEX IF NOT EXISTS category_translations_search_gin_idx ON category_translations USING GIN (to_tsvector('simple', coalesce(name, '') || ' ' || coalesce(description, '')))",
    ];

    /**
     * @var list<string>
     */
    private const array BENCHMARKED_TABLES = [
        'users',
        'questions',
        'question_translations',
        'answers',
        'answer_translations',
        'response_methodology_steps',
        'response_methodology_step_translations',
        'categorizables',
        'question_tags',
        'related_questions',
        'comments',
        'versions',
        'version_comments',
    ];

    private ?string $originalDefaultConnection = null;

    private mixed $originalTelescopeConnection = null;

    private bool $hasCapturedTelescopeConnection = false;

    public function __construct(
        private readonly ConfigRepository $config,
        private readonly DatabaseManager $databaseManager,
        private readonly AvailableLanguageProvider $availableLanguageProvider,
        private readonly PermissionRegistrar $permissionRegistrar,
    ) {}

    /**
     * Resolve the effective scale preset configuration, honoring an optional custom question count override.
     *
     * @return ScalePreset
     */
    public function resolvePreset(string $scale, ?int $customQuestions = null): array
    {
        if (! isset(self::SCALE_PRESETS[$scale])) {
            throw new RuntimeException(sprintf(
                'Unsupported benchmark scale [%s]. Allowed values: %s.',
                $scale,
                implode(', ', array_keys(self::SCALE_PRESETS)),
            ));
        }

        $preset = self::SCALE_PRESETS[$scale];

        if ($customQuestions !== null) {
            if ($customQuestions < 8) {
                throw new RuntimeException('Custom [--questions] override must be at least 8.');
            }

            $normalizedQuestions = $customQuestions - ($customQuestions % 4);

            return [
                'questions' => $normalizedQuestions,
                'extra_users' => min(25_000, max(40, intdiv($normalizedQuestions, 100))),
                'min_free_gb' => round(max(0.2, ($normalizedQuestions / 1_000_000) * 7.0), 2),
            ];
        }

        return $preset;
    }

    /**
     * Validate environment, PostgreSQL connection configuration, and free disk space before provisioning.
     */
    public function assertPreFlightSafety(float $requiredFreeGb, ?string $freeBytesDirectory = null): float
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Refusing to run ephemeral database benchmark in production.');
        }

        $defaultConnection = (string) $this->config->get('database.default', '');
        /** @var array<string, mixed>|null $connectionConfig */
        $connectionConfig = $this->config->get("database.connections.{$defaultConnection}");

        if (! is_array($connectionConfig) || ($connectionConfig['driver'] ?? null) !== 'pgsql') {
            throw new RuntimeException(sprintf(
                'Benchmark requires the active default connection [%s] to use the [pgsql] driver.',
                $defaultConnection,
            ));
        }

        $configuredDatabase = (string) ($connectionConfig['database'] ?? '');

        if ($configuredDatabase === '' || $configuredDatabase === self::BENCHMARK_DATABASE) {
            throw new RuntimeException(sprintf(
                'Primary database must not already be [%s]. Restore your primary DB_DATABASE before running the benchmark.',
                self::BENCHMARK_DATABASE,
            ));
        }

        $targetPath = $freeBytesDirectory ?? base_path();
        $freeBytes = @disk_free_space($targetPath);

        if ($freeBytes === false) {
            throw new RuntimeException('Unable to determine available disk space for pre-flight check.');
        }

        $freeGb = round($freeBytes / (1024 ** 3), 2);

        if ($freeGb < $requiredFreeGb) {
            throw new RuntimeException(sprintf(
                'Insufficient free disk space: %.2f GB available, at least %.2f GB required for this benchmark scale.',
                $freeGb,
                $requiredFreeGb,
            ));
        }

        return $freeGb;
    }

    /**
     * Provision `bayan_benchmark`, run migrations and baseline seeders, bulk-insert deterministic millions of rows, and rebuild indexes.
     *
     * @param  Closure(string): void|null  $onProgress
     * @return DatasetSummary
     */
    public function provisionAndPopulate(
        string $scale,
        float $seed = 0.42,
        ?int $customQuestions = null,
        ?Closure $onProgress = null,
    ): array {
        if ($seed < -1.0 || $seed > 1.0) {
            throw new RuntimeException('PostgreSQL deterministic [--seed] must be between -1.0 and 1.0.');
        }

        $preset = $this->resolvePreset($scale, $customQuestions);
        $this->assertPreFlightSafety($preset['min_free_gb']);
        $this->silenceQueryRecorders();

        $report = static function (string $message) use ($onProgress): void {
            if ($onProgress !== null) {
                $onProgress($message);
            }
        };

        $provisionStartNs = hrtime(true);
        $report('Creating isolated PostgreSQL database [bayan_benchmark]...');
        $this->recreateBenchmarkDatabase();
        $this->activateBenchmarkConnection();

        $report('Running schema migrations and baseline taxonomy seeders...');
        $this->migrateAndSeedBaseline();
        $provisionMs = (hrtime(true) - $provisionStartNs) / 1_000_000;

        $bulkStartNs = hrtime(true);
        $report('Dropping 4 GIN full-text indexes temporarily before bulk load...');
        $this->dropGinIndexes();

        $sampleContext = $this->bulkPopulateTables(
            questionsCount: $preset['questions'],
            extraUsersCount: $preset['extra_users'],
            seed: $seed,
            report: $report,
        );
        $bulkInsertMs = (hrtime(true) - $bulkStartNs) / 1_000_000;

        $indexStartNs = hrtime(true);
        $report('Rebuilding 4 PostgreSQL GIN search indexes, synchronizing sequences, and running ANALYZE...');
        $this->rebuildIndexesSequencesAndAnalyze();
        $this->flushRuntimeCaches();
        $indexAnalyzeMs = (hrtime(true) - $indexStartNs) / 1_000_000;

        $tableCounts = $this->collectTableCounts();
        $totalRows = array_sum($tableCounts);

        $connection = $this->databaseManager->connection(self::BENCHMARK_CONNECTION);
        /** @var object{size: string}|null $sizeRow */
        $sizeRow = $connection->selectOne(
            'SELECT pg_size_pretty(pg_database_size(current_database())) AS size',
        );

        return [
            'database' => self::BENCHMARK_DATABASE,
            'scale' => $scale,
            'seed' => $seed,
            'provision_ms' => round($provisionMs, 2),
            'bulk_insert_ms' => round($bulkInsertMs, 2),
            'index_analyze_ms' => round($indexAnalyzeMs, 2),
            'total_rows' => $totalRows,
            'database_size_pretty' => $sizeRow !== null ? (string) $sizeRow->size : 'unknown',
            'table_counts' => $tableCounts,
            'sample_context' => $sampleContext,
        ];
    }

    /**
     * Restore the primary connection and drop `bayan_benchmark` immediately with `WITH (FORCE)` to reclaim disk space.
     */
    public function dropBenchmarkDatabase(): bool
    {
        $this->restoreOriginalConnection();
        $adminConnection = $this->resolveAdminConnection();

        /** @var object{exists: bool}|null $existsRow */
        $existsRow = $adminConnection->selectOne(
            'SELECT EXISTS(SELECT 1 FROM pg_database WHERE datname = ?) AS exists',
            [self::BENCHMARK_DATABASE],
        );

        $existed = $existsRow !== null && (bool) $existsRow->exists;

        $adminConnection->statement(
            sprintf('DROP DATABASE IF EXISTS %s WITH (FORCE)', self::BENCHMARK_DATABASE),
        );

        $this->databaseManager->purge(self::ADMIN_CONNECTION);

        return $existed;
    }

    /**
     * Restore the application's original default database connection without dropping `bayan_benchmark`.
     */
    public function restoreOriginalConnection(): void
    {
        $this->databaseManager->purge(self::BENCHMARK_CONNECTION);

        if ($this->originalDefaultConnection !== null) {
            $this->config->set('database.default', $this->originalDefaultConnection);
            $this->originalDefaultConnection = null;
        }

        if ($this->hasCapturedTelescopeConnection) {
            $this->config->set('telescope.storage.database.connection', $this->originalTelescopeConnection);
            $this->originalTelescopeConnection = null;
            $this->hasCapturedTelescopeConnection = false;
        }

        $this->flushRuntimeCaches();
    }

    private function silenceQueryRecorders(): void
    {
        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }

        $this->databaseManager->disableQueryLog();
    }

    private function recreateBenchmarkDatabase(): void
    {
        $adminConnection = $this->resolveAdminConnection();
        $adminConnection->statement(
            sprintf('DROP DATABASE IF EXISTS %s WITH (FORCE)', self::BENCHMARK_DATABASE),
        );
        $adminConnection->statement(
            sprintf(
                "CREATE DATABASE %s TEMPLATE template0 ENCODING 'UTF8'",
                self::BENCHMARK_DATABASE,
            ),
        );
    }

    private function resolveAdminConnection(): Connection
    {
        /** @var array<string, mixed>|null $basePgsql */
        $basePgsql = $this->config->get('database.connections.pgsql');

        if (! is_array($basePgsql) || ($basePgsql['driver'] ?? null) !== 'pgsql') {
            throw new RuntimeException('PostgreSQL connection [database.connections.pgsql] is not configured.');
        }

        $configuredDb = (string) ($basePgsql['database'] ?? 'postgres');
        $maintenanceDb = $configuredDb !== '' && $configuredDb !== self::BENCHMARK_DATABASE
            ? $configuredDb
            : 'postgres';

        $adminConfig = $basePgsql;
        $adminConfig['database'] = $maintenanceDb;

        $this->config->set('database.connections.'.self::ADMIN_CONNECTION, $adminConfig);
        $this->databaseManager->purge(self::ADMIN_CONNECTION);

        return $this->databaseManager->connection(self::ADMIN_CONNECTION);
    }

    private function activateBenchmarkConnection(): void
    {
        if ($this->originalDefaultConnection === null) {
            $this->originalDefaultConnection = (string) $this->config->get('database.default', 'pgsql');
        }

        if (! $this->hasCapturedTelescopeConnection) {
            $this->originalTelescopeConnection = $this->config->get('telescope.storage.database.connection');
            $this->hasCapturedTelescopeConnection = true;
        }

        /** @var array<string, mixed> $basePgsql */
        $basePgsql = $this->config->get('database.connections.pgsql');
        $benchmarkConfig = $basePgsql;
        $benchmarkConfig['database'] = self::BENCHMARK_DATABASE;

        $this->config->set('database.connections.'.self::BENCHMARK_CONNECTION, $benchmarkConfig);
        $this->config->set('database.default', self::BENCHMARK_CONNECTION);
        $this->config->set('telescope.storage.database.connection', self::BENCHMARK_CONNECTION);
        $this->databaseManager->purge(self::BENCHMARK_CONNECTION);
        $this->databaseManager->connection(self::BENCHMARK_CONNECTION)->disableQueryLog();
        $this->flushRuntimeCaches();
    }

    private function migrateAndSeedBaseline(): void
    {
        $exitCode = Artisan::call('migrate', [
            '--database' => self::BENCHMARK_CONNECTION,
            '--force' => true,
            '--no-interaction' => true,
        ]);

        if ($exitCode !== 0) {
            throw new RuntimeException('Failed to run migrations on [bayan_benchmark]: '.Artisan::output());
        }

        foreach ([
            RoleAndPermissionSeeder::class,
            LanguageSeeder::class,
            TaxonomySeeder::class,
            ExtendedTaxonomySeeder::class,
            RichCommunityUsersSeeder::class,
        ] as $seederClass) {
            $seedExit = Artisan::call('db:seed', [
                '--class' => $seederClass,
                '--database' => self::BENCHMARK_CONNECTION,
                '--force' => true,
                '--no-interaction' => true,
            ]);

            if ($seedExit !== 0) {
                throw new RuntimeException("Failed running baseline seeder [{$seederClass}]: ".Artisan::output());
            }
        }

        $this->flushRuntimeCaches();
    }

    private function dropGinIndexes(): void
    {
        $connection = $this->databaseManager->connection(self::BENCHMARK_CONNECTION);

        foreach (self::GIN_INDEX_DROPS as $sql) {
            $connection->statement($sql);
        }
    }

    /**
     * Execute deterministic chunked `generate_series` bulk inserts across all 13 benchmarked tables.
     *
     * @param  Closure(string): void  $report
     * @return array{
     *     arabic_language_id: int,
     *     english_language_id: int,
     *     sample_question_id: int,
     *     sample_category_slug: string,
     *     sample_tag_slug: string,
     *     admin_user_id: int,
     *     contributor_user_id: int,
     * }
     */
    private function bulkPopulateTables(
        int $questionsCount,
        int $extraUsersCount,
        float $seed,
        Closure $report,
    ): array {
        $connection = $this->databaseManager->connection(self::BENCHMARK_CONNECTION);
        $connection->statement('SET synchronous_commit = OFF');
        $connection->select('SELECT setseed(?::double precision)', [$seed]);

        $arabicLanguageId = (int) $connection->table('languages')->where('code', 'ar')->value('id');
        $englishLanguageId = (int) $connection->table('languages')->where('code', 'en')->value('id');

        if ($arabicLanguageId < 1 || $englishLanguageId < 1) {
            throw new RuntimeException('Baseline languages [ar] and [en] must exist in [bayan_benchmark].');
        }

        /** @var list<object{id: int, slug: string}> $questionCategories */
        $questionCategories = $connection->table('categories')
            ->select(['id', 'slug'])
            ->where('type', self::CATEGORY_TYPE_QUESTION)
            ->orderBy('id')
            ->get()
            ->all();

        /** @var list<object{id: int, slug: string}> $tags */
        $tags = $connection->table('tags')
            ->select(['id', 'slug'])
            ->orderBy('id')
            ->get()
            ->all();

        if ($questionCategories === [] || $tags === []) {
            throw new RuntimeException('Baseline categories and tags must exist before bulk loading.');
        }

        $categoryIdsLiteral = $this->toPostgresIntArrayLiteral(
            array_map(static fn (object $row): int => (int) $row->id, $questionCategories),
        );
        $categoryCount = count($questionCategories);

        $tagIdsLiteral = $this->toPostgresIntArrayLiteral(
            array_map(static fn (object $row): int => (int) $row->id, $tags),
        );
        $tagCount = count($tags);

        $adminUserId = $this->resolveRoleUserId($connection, RoleName::SuperAdmin->value)
            ?? $this->resolveRoleUserId($connection, RoleName::Admin->value)
            ?? (int) $connection->table('users')->orderBy('id')->value('id');

        $baseMaxUserId = (int) $connection->table('users')->max('id');
        $firstBenchUserId = $baseMaxUserId + 1;

        $report(sprintf('Bulk-inserting %s synthetic contributors...', number_format($extraUsersCount)));
        $connection->statement(
            <<<'SQL'
            INSERT INTO users (id, name, email, email_verified_at, password, is_active, created_at, updated_at)
            SELECT
                ?::bigint + gs - 1,
                'مساهم قياس رقم ' || gs,
                'bench.user.' || gs || '@bayan.benchmark',
                NOW() - INTERVAL '30 days',
                ?::text,
                TRUE,
                NOW() - INTERVAL '60 days',
                NOW() - INTERVAL '30 days'
            FROM generate_series(1::bigint, ?::bigint) AS gs
            SQL,
            [$firstBenchUserId, self::STATIC_PASSWORD_HASH, $extraUsersCount],
        );

        $userRoleId = (int) $connection->table('roles')
            ->where('name', RoleName::User->value)
            ->value('id');

        if ($userRoleId > 0) {
            $connection->table('model_has_roles')->insertOrIgnore([
                'role_id' => $userRoleId,
                'model_type' => 'user',
                'model_id' => $firstBenchUserId,
            ]);
        }

        $approvedStatus = ContentStatus::Approved->value;
        $pendingStatus = ContentStatus::Pending->value;
        $rejectedStatus = ContentStatus::Rejected->value;

        $report(sprintf('Bulk-inserting %s questions...', number_format($questionsCount)));
        $this->runInBatches($questionsCount, function (int $start, int $end) use (
            $connection,
            $firstBenchUserId,
            $extraUsersCount,
            $adminUserId,
            $approvedStatus,
            $pendingStatus,
            $rejectedStatus,
        ): void {
            $connection->statement(
                <<<SQL
                INSERT INTO questions (id, user_id, status, reviewed_by, reviewed_at, created_at, updated_at, deleted_at)
                SELECT
                    gs,
                    {$firstBenchUserId} + ((gs - 1) % {$extraUsersCount}),
                    CASE
                        WHEN gs % 100 < 90 THEN {$approvedStatus}
                        WHEN gs % 100 < 97 THEN {$pendingStatus}
                        ELSE {$rejectedStatus}
                    END,
                    CASE WHEN gs % 100 < 90 OR gs % 100 >= 97 THEN {$adminUserId} ELSE NULL END,
                    CASE WHEN gs % 100 < 90 OR gs % 100 >= 97 THEN NOW() - ((gs % 365) || ' days')::interval ELSE NULL END,
                    NOW() - ((gs % 730) || ' days')::interval - ((gs % 86400) || ' seconds')::interval,
                    NOW() - ((gs % 365) || ' days')::interval,
                    CASE WHEN gs % 50 = 49 THEN NOW() - INTERVAL '1 day' ELSE NULL END
                FROM generate_series(?::bigint, ?::bigint) AS gs
                SQL,
                [$start, $end],
            );
        });

        $report(sprintf('Bulk-inserting %s bilingual question_translations...', number_format($questionsCount * 2)));
        $this->runInBatches($questionsCount, function (int $start, int $end) use (
            $connection,
            $arabicLanguageId,
            $englishLanguageId,
            $adminUserId,
            $approvedStatus,
            $pendingStatus,
            $rejectedStatus,
        ): void {
            $connection->statement(
                <<<SQL
                INSERT INTO question_translations (
                    question_id, language_id, title, body, status, translated_by, reviewed_by, reviewed_at, created_at, updated_at
                )
                SELECT
                    gs,
                    lang.lang_id,
                    CASE
                        WHEN lang.is_ar THEN
                            'تحرير مسألة ' ||
                            (ARRAY['المعرفة','الوجود','الأخلاق','التاريخ','المنطق','اللغة','الحضارة','الفلسفة'])[1 + (gs % 8)] ||
                            ' في ' ||
                            (ARRAY['أصول الاستدلال','نقد المصادر','فقه المقاصد','ضوابط البرهان','تحليل الخطاب','مناهج البحث'])[1 + (gs % 6)] ||
                            CASE WHEN gs % 2000 = 1 THEN ' الزمكانية' WHEN gs % 200 = 1 THEN ' الاستقراء' WHEN gs % 20 = 1 THEN ' برهاني' ELSE '' END ||
                            ' رقم ' || gs
                        ELSE
                            'Scholarly Inquiry on ' ||
                            (ARRAY['Epistemology','Ontology','Ethics','Historiography','Logic','Linguistics','Civilization','Metaphysics'])[1 + (gs % 8)] ||
                            ' and ' ||
                            (ARRAY['Demonstrative Proof','Source Criticism','Normative Principles','Analytical Rigor','Discourse Method','Comparative Synthesis'])[1 + (gs % 6)] ||
                            CASE WHEN gs % 2000 = 1 THEN ' spatiotemporal' WHEN gs % 200 = 1 THEN ' inductive' WHEN gs % 20 = 1 THEN ' epistemic' ELSE '' END ||
                            ' #' || gs
                    END,
                    CASE
                        WHEN lang.is_ar THEN
                            'يتناول هذا السؤال العلمي رقم ' || gs || ' دلائل الضبط المنهجي والمقارنة النقدية بين المدارس المعرفية مع تحرير موضع النزاع وبناء المقدمات العقلية والنقلية.'
                        ELSE
                            'This scholarly inquiry #' || gs || ' examines methodological foundations, comparative analytical frameworks, and primary textual evidence across classical and contemporary schools.'
                    END,
                    CASE
                        WHEN gs % 100 < 90 THEN {$approvedStatus}
                        WHEN gs % 100 < 97 THEN {$pendingStatus}
                        ELSE {$rejectedStatus}
                    END,
                    {$adminUserId},
                    CASE WHEN gs % 100 < 90 OR gs % 100 >= 97 THEN {$adminUserId} ELSE NULL END,
                    CASE WHEN gs % 100 < 90 OR gs % 100 >= 97 THEN NOW() - ((gs % 365) || ' days')::interval ELSE NULL END,
                    NOW() - ((gs % 730) || ' days')::interval,
                    NOW() - ((gs % 365) || ' days')::interval
                FROM generate_series(?::bigint, ?::bigint) AS gs
                CROSS JOIN (
                    VALUES ({$arabicLanguageId}, TRUE), ({$englishLanguageId}, FALSE)
                ) AS lang(lang_id, is_ar)
                SQL,
                [$start, $end],
            );
        });

        $report(sprintf('Bulk-inserting %s answers...', number_format($questionsCount)));
        $this->runInBatches($questionsCount, function (int $start, int $end) use (
            $connection,
            $questionsCount,
            $firstBenchUserId,
            $extraUsersCount,
            $adminUserId,
            $approvedStatus,
            $pendingStatus,
            $rejectedStatus,
        ): void {
            $connection->statement(
                <<<SQL
                INSERT INTO answers (id, question_id, user_id, status, reviewed_by, reviewed_at, created_at, updated_at, deleted_at)
                SELECT
                    gs,
                    LEAST({$questionsCount}, (((gs - 1) / 4) * 4) + 1 + ((gs - 1) % 3)),
                    {$firstBenchUserId} + ((gs * 3) % {$extraUsersCount}),
                    CASE
                        WHEN gs % 100 < 88 THEN {$approvedStatus}
                        WHEN gs % 100 < 96 THEN {$pendingStatus}
                        ELSE {$rejectedStatus}
                    END,
                    CASE WHEN gs % 100 < 88 OR gs % 100 >= 96 THEN {$adminUserId} ELSE NULL END,
                    CASE WHEN gs % 100 < 88 OR gs % 100 >= 96 THEN NOW() - ((gs % 300) || ' days')::interval ELSE NULL END,
                    NOW() - ((gs % 600) || ' days')::interval,
                    NOW() - ((gs % 300) || ' days')::interval,
                    CASE WHEN gs % 100 = 99 THEN NOW() - INTERVAL '1 day' ELSE NULL END
                FROM generate_series(?::bigint, ?::bigint) AS gs
                SQL,
                [$start, $end],
            );
        });

        $report(sprintf('Bulk-inserting %s bilingual answer_translations...', number_format($questionsCount * 2)));
        $this->runInBatches($questionsCount, function (int $start, int $end) use (
            $connection,
            $arabicLanguageId,
            $englishLanguageId,
            $adminUserId,
            $approvedStatus,
            $pendingStatus,
            $rejectedStatus,
        ): void {
            $connection->statement(
                <<<SQL
                INSERT INTO answer_translations (
                    answer_id, language_id, short_answer, detailed_answer, status, translated_by, reviewed_by, reviewed_at, created_at, updated_at
                )
                SELECT
                    gs,
                    lang.lang_id,
                    CASE
                        WHEN lang.is_ar THEN
                            'خلاصة الجواب المنهجي رقم ' || gs ||
                            CASE WHEN gs % 1500 = 2 THEN ' حتمية السببية' ELSE '' END
                        ELSE
                            'Concise methodological answer summary #' || gs ||
                            CASE WHEN gs % 1500 = 2 THEN ' causal determinism' ELSE '' END
                    END,
                    CASE
                        WHEN lang.is_ar THEN
                            'تفصيل الاستدلال والتحرير العلمي للجواب رقم ' || gs || ' مع توثيق الشواهد [Ref: موسوعة بيان، ج' || (1 + (gs % 12)) || '، ص' || (10 + (gs % 450)) || '].'
                        ELSE
                            'Comprehensive analytical synthesis for answer #' || gs || ' citing primary references [Ref: Bayan Compendium, Vol. ' || (1 + (gs % 12)) || ', p. ' || (10 + (gs % 450)) || '].'
                    END,
                    CASE
                        WHEN gs % 100 < 88 THEN {$approvedStatus}
                        WHEN gs % 100 < 96 THEN {$pendingStatus}
                        ELSE {$rejectedStatus}
                    END,
                    {$adminUserId},
                    CASE WHEN gs % 100 < 88 OR gs % 100 >= 96 THEN {$adminUserId} ELSE NULL END,
                    CASE WHEN gs % 100 < 88 OR gs % 100 >= 96 THEN NOW() - ((gs % 300) || ' days')::interval ELSE NULL END,
                    NOW() - ((gs % 600) || ' days')::interval,
                    NOW() - ((gs % 300) || ' days')::interval
                FROM generate_series(?::bigint, ?::bigint) AS gs
                CROSS JOIN (
                    VALUES ({$arabicLanguageId}, TRUE), ({$englishLanguageId}, FALSE)
                ) AS lang(lang_id, is_ar)
                SQL,
                [$start, $end],
            );
        });

        $methodologyTypesCount = self::METHODOLOGY_TYPES_COUNT;
        $report(sprintf('Bulk-inserting %s response_methodology_steps & translations...', number_format($questionsCount * 2)));
        $this->runInBatches($questionsCount, function (int $start, int $end) use (
            $connection,
            $methodologyTypesCount,
            $arabicLanguageId,
            $adminUserId,
            $approvedStatus,
        ): void {
            $connection->statement(
                <<<SQL
                INSERT INTO response_methodology_steps (id, answer_id, methodology_type, step_order, created_at, updated_at)
                SELECT
                    gs,
                    1 + ((gs - 1) / 2),
                    1 + ((gs - 1) % {$methodologyTypesCount}),
                    1 + ((gs - 1) % 2),
                    NOW() - INTERVAL '30 days',
                    NOW() - INTERVAL '15 days'
                FROM generate_series(?::bigint, ?::bigint) AS gs
                SQL,
                [$start, $end],
            );

            $connection->statement(
                <<<SQL
                INSERT INTO response_methodology_step_translations (
                    step_id, language_id, name, description, status, translated_by, reviewed_by, reviewed_at, created_at, updated_at
                )
                SELECT
                    gs,
                    {$arabicLanguageId},
                    'الخطوة المنهجية رقم ' || (1 + ((gs - 1) % 2)),
                    'بيان وجه الاستدلال وضبط المقدمات في الخطوة رقم ' || gs || '.',
                    {$approvedStatus},
                    {$adminUserId},
                    {$adminUserId},
                    NOW() - INTERVAL '15 days',
                    NOW() - INTERVAL '30 days',
                    NOW() - INTERVAL '15 days'
                FROM generate_series(?::bigint, ?::bigint) AS gs
                SQL,
                [$start, $end],
            );
        });

        $relatedCount = max(1, min(intdiv($questionsCount * 3, 10), $questionsCount - 2));
        $report(sprintf(
            'Bulk-inserting %s categorizables, %s question_tags, and %s related_questions...',
            number_format($questionsCount),
            number_format($questionsCount),
            number_format($relatedCount),
        ));
        $this->runInBatches($questionsCount, function (int $start, int $end) use (
            $connection,
            $categoryIdsLiteral,
            $categoryCount,
            $tagIdsLiteral,
            $tagCount,
        ): void {
            $connection->statement(
                <<<SQL
                INSERT INTO categorizables (category_id, categorizable_type, categorizable_id, created_at, updated_at)
                SELECT
                    ({$categoryIdsLiteral})[1 + ((gs - 1) % {$categoryCount})],
                    'question',
                    gs,
                    NOW() - INTERVAL '30 days',
                    NOW() - INTERVAL '30 days'
                FROM generate_series(?::bigint, ?::bigint) AS gs
                SQL,
                [$start, $end],
            );

            $connection->statement(
                <<<SQL
                INSERT INTO question_tags (question_id, tag_id, created_at, updated_at)
                SELECT
                    gs,
                    ({$tagIdsLiteral})[1 + ((gs - 1) % {$tagCount})],
                    NOW() - INTERVAL '30 days',
                    NOW() - INTERVAL '30 days'
                FROM generate_series(?::bigint, ?::bigint) AS gs
                SQL,
                [$start, $end],
            );
        });

        $this->runInBatches($relatedCount, function (int $start, int $end) use ($connection, $questionsCount): void {
            $connection->statement(
                <<<SQL
                INSERT INTO related_questions (question_id, related_question_id, created_at, updated_at)
                SELECT
                    gs,
                    LEAST({$questionsCount}, gs + 1 + (gs % 2)),
                    NOW() - INTERVAL '20 days',
                    NOW() - INTERVAL '20 days'
                FROM generate_series(?::bigint, ?::bigint) AS gs
                SQL,
                [$start, $end],
            );
        });

        $halfQuestions = max(1, intdiv($questionsCount, 2));
        $report(sprintf('Bulk-inserting %s engagement comments...', number_format($questionsCount)));
        $this->runInBatches($questionsCount, function (int $start, int $end) use (
            $connection,
            $halfQuestions,
            $firstBenchUserId,
            $extraUsersCount,
        ): void {
            $connection->statement(
                <<<SQL
                INSERT INTO comments (id, question_id, user_id, body, created_at, updated_at, deleted_at)
                SELECT
                    gs,
                    1 + ((gs - 1) % {$halfQuestions}),
                    {$firstBenchUserId} + ((gs * 11) % {$extraUsersCount}),
                    'تعليق نقاشي علمي رقم ' || gs || ' حول تحرير موضع الاستدلال وتطبيقاته.',
                    NOW() - ((gs % 180) || ' days')::interval,
                    NOW() - ((gs % 90) || ' days')::interval,
                    CASE WHEN gs % 20 = 19 THEN NOW() - INTERVAL '1 day' ELSE NULL END
                FROM generate_series(?::bigint, ?::bigint) AS gs
                SQL,
                [$start, $end],
            );
        });

        $versionApproved = VersionStatus::Approved->value;
        $versionPending = VersionStatus::Pending->value;
        $versionRejected = VersionStatus::Rejected->value;
        $versionCommentsCount = max(1, intdiv($questionsCount * 3, 10));

        $report(sprintf(
            'Bulk-inserting %s moderation versions & %s version_comments...',
            number_format($questionsCount),
            number_format($versionCommentsCount),
        ));
        $this->runInBatches($questionsCount, function (int $start, int $end) use (
            $connection,
            $arabicLanguageId,
            $firstBenchUserId,
            $extraUsersCount,
            $adminUserId,
            $versionApproved,
            $versionPending,
            $versionRejected,
        ): void {
            $connection->statement(
                <<<SQL
                INSERT INTO versions (
                    id, versionable_type, versionable_id, version_number, base_version_id, snapshot, status, submitted_by, reviewed_by, reviewed_at, created_at
                )
                SELECT
                    gs,
                    CASE gs % 4
                        WHEN 0 THEN 'question'
                        WHEN 1 THEN 'question_translation'
                        WHEN 2 THEN 'answer'
                        ELSE 'comment'
                    END,
                    1 + ((gs - 1) / 4),
                    1,
                    NULL,
                    jsonb_build_object(
                        'benchmark_revision', gs,
                        'language_id', {$arabicLanguageId},
                        'title', 'مقترح مراجعة علمية رقم ' || gs
                    ),
                    CASE
                        WHEN gs % 100 < 75 THEN {$versionApproved}
                        WHEN gs % 100 < 95 THEN {$versionPending}
                        ELSE {$versionRejected}
                    END,
                    {$firstBenchUserId} + ((gs - 1) % {$extraUsersCount}),
                    CASE WHEN gs % 100 < 75 OR gs % 100 >= 95 THEN {$adminUserId} ELSE NULL END,
                    CASE WHEN gs % 100 < 75 OR gs % 100 >= 95 THEN NOW() - ((gs % 120) || ' days')::interval ELSE NULL END,
                    NOW() - ((gs % 240) || ' days')::interval - ((gs % 86400) || ' seconds')::interval
                FROM generate_series(?::bigint, ?::bigint) AS gs
                SQL,
                [$start, $end],
            );
        });

        $this->runInBatches($versionCommentsCount, function (int $start, int $end) use (
            $connection,
            $adminUserId,
        ): void {
            $connection->statement(
                <<<SQL
                INSERT INTO version_comments (id, version_id, user_id, comment_type, body, created_at, updated_at)
                SELECT
                    gs,
                    gs,
                    {$adminUserId},
                    gs % 3,
                    'ملاحظة تحكيم ومراجعة منهجية على النسخة رقم ' || gs || '.',
                    NOW() - ((gs % 90) || ' days')::interval,
                    NOW() - ((gs % 90) || ' days')::interval
                FROM generate_series(?::bigint, ?::bigint) AS gs
                SQL,
                [$start, $end],
            );
        });

        return [
            'arabic_language_id' => $arabicLanguageId,
            'english_language_id' => $englishLanguageId,
            'sample_question_id' => 1,
            'sample_category_slug' => (string) $questionCategories[0]->slug,
            'sample_tag_slug' => (string) $tags[0]->slug,
            'admin_user_id' => $adminUserId,
            'contributor_user_id' => $firstBenchUserId,
        ];
    }

    private function rebuildIndexesSequencesAndAnalyze(): void
    {
        $connection = $this->databaseManager->connection(self::BENCHMARK_CONNECTION);

        foreach (self::GIN_INDEX_CREATES as $sql) {
            $connection->statement($sql);
        }

        foreach ([
            'users',
            'questions',
            'question_translations',
            'answers',
            'answer_translations',
            'response_methodology_steps',
            'response_methodology_step_translations',
            'comments',
            'versions',
            'version_comments',
        ] as $serialTable) {
            $connection->statement(
                <<<SQL
                SELECT setval(
                    pg_get_serial_sequence('{$serialTable}', 'id'),
                    COALESCE((SELECT MAX(id) FROM {$serialTable}), 1),
                    true
                )
                SQL,
            );
        }

        $connection->statement('SET synchronous_commit = ON');

        foreach (self::BENCHMARKED_TABLES as $table) {
            $connection->statement("ANALYZE {$table}");
        }
    }

    /**
     * @return array<string, int>
     */
    private function collectTableCounts(): array
    {
        $connection = $this->databaseManager->connection(self::BENCHMARK_CONNECTION);
        $counts = [];

        foreach (self::BENCHMARKED_TABLES as $table) {
            $counts[$table] = (int) $connection->table($table)->count();
        }

        return $counts;
    }

    private function flushRuntimeCaches(): void
    {
        $this->availableLanguageProvider->clearCache();
        $this->permissionRegistrar->forgetCachedPermissions();
        Cache::flush();
    }

    private function resolveRoleUserId(Connection $connection, string $roleName): ?int
    {
        $userId = $connection->table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('users', 'users.id', '=', 'model_has_roles.model_id')
            ->where('roles.name', $roleName)
            ->where('model_has_roles.model_type', 'user')
            ->where('users.is_active', true)
            ->whereNull('users.deleted_at')
            ->orderBy('users.id')
            ->value('users.id');

        return is_numeric($userId) ? (int) $userId : null;
    }

    /**
     * @param  list<int>  $ids
     */
    private function toPostgresIntArrayLiteral(array $ids): string
    {
        return 'ARRAY['.implode(',', $ids).']::bigint[]';
    }

    /**
     * @param  Closure(int, int): void  $callback
     */
    private function runInBatches(int $totalCount, Closure $callback): void
    {
        for ($start = 1; $start <= $totalCount; $start += self::BATCH_SIZE) {
            $end = min($totalCount, $start + self::BATCH_SIZE - 1);
            $callback($start, $end);
        }
    }
}
