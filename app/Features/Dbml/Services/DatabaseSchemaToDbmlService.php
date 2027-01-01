<?php

declare(strict_types=1);

namespace App\Features\Dbml\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

final class DatabaseSchemaToDbmlService
{
    /**
     * @var list<string>
     */
    private const SYSTEM_TABLES = [
        'migrations',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'sessions',
        'password_reset_tokens',
        'personal_access_tokens',
    ];

    /**
     * @var list<string>
     */
    private const ALLOWED_POSTGRES_SSLMODES = [
        'disable',
        'allow',
        'prefer',
        'require',
        'verify-ca',
        'verify-full',
    ];

    /**
     * @return array{driver: string, database: string}
     */
    public function describeDefaultConnection(): array
    {
        $this->ensureLocalEnvironment();

        $connectionName = (string) Config::get('database.default', 'pgsql');
        /** @var array<string, mixed> $connectionConfig */
        $connectionConfig = (array) Config::get("database.connections.{$connectionName}", []);
        $driver = (string) ($connectionConfig['driver'] ?? $connectionName);
        $database = (string) ($connectionConfig['database'] ?? '');

        if ($driver === 'sqlite' && $database !== '') {
            $database = basename($database);
        }

        return [
            'driver' => $driver,
            'database' => $database,
        ];
    }

    /**
     * @param  array{
     *     mode: 'default'|'custom',
     *     connection_url?: string|null,
     *     driver?: string|null,
     *     schema?: string|null,
     *     include_system_tables?: bool,
     *     include_indexes?: bool,
     * }  $options
     * @return array{
     *     dbml: string,
     *     stats: array{
     *         driver: string,
     *         database: string,
     *         schema: string|null,
     *         tables: int,
     *         columns: int,
     *         references: int,
     *         enums: int,
     *     },
     * }
     */
    public function generate(array $options): array
    {
        $this->ensureLocalEnvironment();

        $includeSystemTables = (bool) ($options['include_system_tables'] ?? false);
        $includeIndexes = (bool) ($options['include_indexes'] ?? true);
        $requestedSchema = isset($options['schema']) && trim((string) $options['schema']) !== ''
            ? trim((string) $options['schema'])
            : null;

        if ($options['mode'] === 'default') {
            $connectionName = (string) Config::get('database.default', 'pgsql');
            $connection = DB::connection($connectionName);
            $driver = $connection->getDriverName();
            $pdo = $connection->getPdo();
            $database = (string) $connection->getDatabaseName();
            $schema = $requestedSchema ?? $this->defaultSchemaForDriver($driver, $database);
        } else {
            $connectionUrl = trim((string) ($options['connection_url'] ?? ''));

            if ($connectionUrl === '') {
                throw new InvalidArgumentException('A read-only connection URL or SQLite path is required.');
            }

            $parsed = $this->openCustomReadOnlyPdo($connectionUrl, $options['driver'] ?? null);
            $pdo = $parsed['pdo'];
            $driver = $parsed['driver'];
            $database = $parsed['database'];
            $schema = $requestedSchema ?? $this->defaultSchemaForDriver($driver, $database);
        }

        if ($driver === 'sqlite' && $database !== ':memory:' && $database !== '') {
            $database = basename($database);
        }

        $introspected = match ($driver) {
            'pgsql' => $this->introspectPostgres($pdo, $schema ?? 'public', $includeSystemTables, $includeIndexes),
            'mysql', 'mariadb' => $this->introspectMysql($pdo, $schema ?? $database, $includeSystemTables, $includeIndexes),
            'sqlite' => $this->introspectSqlite($pdo, $includeSystemTables, $includeIndexes),
            default => throw new InvalidArgumentException("Unsupported database driver: {$driver}."),
        };

        $dbml = $this->renderDbml(
            driver: $driver,
            database: $database !== '' ? $database : 'database',
            enums: $introspected['enums'],
            tables: $introspected['tables'],
            references: $introspected['references'],
        );

        $totalColumns = 0;

        foreach ($introspected['tables'] as $table) {
            $totalColumns += count($table['columns']);
        }

        return [
            'dbml' => $dbml,
            'stats' => [
                'driver' => $driver,
                'database' => $database,
                'schema' => $schema,
                'tables' => count($introspected['tables']),
                'columns' => $totalColumns,
                'references' => count($introspected['references']),
                'enums' => count($introspected['enums']),
            ],
        ];
    }

    private function defaultSchemaForDriver(string $driver, string $database): ?string
    {
        return match ($driver) {
            'pgsql' => 'public',
            'mysql', 'mariadb' => $database !== '' ? $database : null,
            default => null,
        };
    }

    /**
     * @return array{pdo: PDO, driver: string, database: string}
     */
    private function openCustomReadOnlyPdo(string $connectionUrl, ?string $explicitDriver): array
    {
        if ($explicitDriver === 'sqlite' || str_starts_with($connectionUrl, 'sqlite:')) {
            $path = $this->resolveSqlitePath($connectionUrl);
            $dsn = $path === ':memory:' ? 'sqlite::memory:' : "sqlite:{$path}";

            $pdoOptions = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ];

            if ($path !== ':memory:' && defined('Pdo\Sqlite::ATTR_OPEN_FLAGS') && defined('Pdo\Sqlite::OPEN_READONLY')) {
                /** @var int $openFlagsConst */
                $openFlagsConst = constant('Pdo\Sqlite::ATTR_OPEN_FLAGS');
                /** @var int $readOnlyConst */
                $readOnlyConst = constant('Pdo\Sqlite::OPEN_READONLY');
                $pdoOptions[$openFlagsConst] = $readOnlyConst;
            }

            try {
                $pdo = new PDO($dsn, null, null, $pdoOptions);
            } catch (Throwable $exception) {
                throw new RuntimeException('Unable to open SQLite database in read-only mode: '.$exception->getMessage(), 0, $exception);
            }

            return [
                'pdo' => $pdo,
                'driver' => 'sqlite',
                'database' => $path,
            ];
        }

        $parts = parse_url($connectionUrl);

        if ($parts === false || ! isset($parts['scheme'])) {
            throw new InvalidArgumentException('Invalid database connection URL format.');
        }

        $scheme = strtolower($parts['scheme']);
        $driver = match ($scheme) {
            'postgres', 'postgresql', 'pgsql' => 'pgsql',
            'mysql' => 'mysql',
            'mariadb' => 'mariadb',
            default => '',
        };

        if ($driver === '') {
            throw new InvalidArgumentException("Unsupported connection scheme \"{$scheme}\". Allowed: pgsql, mysql, mariadb, sqlite.");
        }

        $host = $parts['host'] ?? '127.0.0.1';
        $port = $parts['port'] ?? ($driver === 'pgsql' ? 5432 : 3306);
        $database = isset($parts['path']) ? rawurldecode(ltrim($parts['path'], '/')) : '';
        $username = isset($parts['user']) ? rawurldecode($parts['user']) : '';
        $password = isset($parts['pass']) ? rawurldecode($parts['pass']) : '';

        if ($database === '') {
            throw new InvalidArgumentException('Database name is missing in the connection URL.');
        }

        if (preg_match('/[;\s\x00-\x1f]/', $host) === 1) {
            throw new InvalidArgumentException('Invalid database host in connection URL.');
        }

        if ($port < 1) {
            throw new InvalidArgumentException('Database port must be between 1 and 65535.');
        }

        if (preg_match('/[;\x00-\x1f]/', $database) === 1) {
            throw new InvalidArgumentException('Invalid database name in connection URL.');
        }

        $query = [];

        if (isset($parts['query'])) {
            parse_str($parts['query'], $query);
        }

        if ($driver === 'pgsql') {
            $dsn = "pgsql:host={$host};port={$port};dbname={$database}";

            if (isset($query['sslmode']) && is_string($query['sslmode']) && $query['sslmode'] !== '') {
                $sslMode = strtolower(trim($query['sslmode']));

                if (! in_array($sslMode, self::ALLOWED_POSTGRES_SSLMODES, true)) {
                    throw new InvalidArgumentException('Invalid PostgreSQL sslmode option in connection URL.');
                }

                $dsn .= ';sslmode='.$sslMode;
            }
        } else {
            $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";
        }

        try {
            $pdo = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 5,
            ]);

            if ($driver === 'pgsql') {
                $pdo->exec('SET default_transaction_read_only = on');
            } else {
                $pdo->exec('SET SESSION TRANSACTION READ ONLY');
            }
        } catch (Throwable $exception) {
            throw new RuntimeException('Unable to connect to the database. Verify host, port, credentials, and network access.', 0, $exception);
        }

        return [
            'pdo' => $pdo,
            'driver' => $driver,
            'database' => $database,
        ];
    }

    private function ensureLocalEnvironment(): void
    {
        if (! app()->isLocal()) {
            throw new RuntimeException('DBML schema introspection is restricted to the local environment.');
        }
    }

    private function resolveSqlitePath(string $connectionUrl): string
    {
        if (str_starts_with($connectionUrl, 'sqlite://')) {
            $path = substr($connectionUrl, strlen('sqlite://'));
        } elseif (str_starts_with($connectionUrl, 'sqlite:')) {
            $path = substr($connectionUrl, strlen('sqlite:'));
        } else {
            $path = $connectionUrl;
        }

        $path = trim($path);

        if ($path === '' || $path === ':memory:') {
            throw new InvalidArgumentException('Provide a valid path to an existing SQLite database file.');
        }

        $realPath = realpath($path);

        if ($realPath === false || ! is_file($realPath)) {
            throw new InvalidArgumentException('The specified SQLite database file does not exist.');
        }

        return $realPath;
    }

    /**
     * @return array{
     *     enums: list<array{name: string, values: list<string>}>,
     *     tables: list<array{
     *         name: string,
     *         columns: list<array{
     *             name: string,
     *             type: string,
     *             pk: bool,
     *             not_null: bool,
     *             unique: bool,
     *             increment: bool,
     *             default: string|null,
     *             note: string|null,
     *         }>,
     *         indexes: list<array{columns: list<string>, unique: bool, pk: bool, name: string|null}>,
     *         note: string|null,
     *     }>,
     *     references: list<array{
     *         from_table: string,
     *         from_column: string,
     *         to_table: string,
     *         to_column: string,
     *         cardinality: string,
     *         on_delete: string|null,
     *         on_update: string|null,
     *     }>,
     * }
     */
    private function introspectPostgres(PDO $pdo, string $schema, bool $includeSystemTables, bool $includeIndexes): array
    {
        $enumStmt = $pdo->prepare(<<<'SQL'
            SELECT t.typname AS enum_name, e.enumlabel AS enum_value
            FROM pg_type t
            JOIN pg_enum e ON t.oid = e.enumtypid
            JOIN pg_catalog.pg_namespace n ON n.oid = t.typnamespace
            WHERE n.nspname = :schema
            ORDER BY t.typname, e.enumsortorder
        SQL);
        $enumStmt->execute(['schema' => $schema]);
        /** @var array<string, list<string>> $enumMap */
        $enumMap = [];

        foreach ($enumStmt->fetchAll() as $row) {
            $name = (string) $row['enum_name'];
            $enumMap[$name][] = (string) $row['enum_value'];
        }

        $enums = [];

        foreach ($enumMap as $name => $values) {
            $enums[] = ['name' => $name, 'values' => $values];
        }

        $tablesStmt = $pdo->prepare(<<<'SQL'
            SELECT c.relname AS table_name, obj_description(c.oid, 'pg_class') AS table_note
            FROM pg_class c
            JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE n.nspname = :schema AND c.relkind IN ('r', 'p')
            ORDER BY c.relname
        SQL);
        $tablesStmt->execute(['schema' => $schema]);
        $tableRows = $tablesStmt->fetchAll();

        $pkStmt = $pdo->prepare(<<<'SQL'
            SELECT tc.table_name, kcu.column_name
            FROM information_schema.table_constraints tc
            JOIN information_schema.key_column_usage kcu
                ON tc.constraint_name = kcu.constraint_name
                AND tc.table_schema = kcu.table_schema
                AND tc.table_name = kcu.table_name
            WHERE tc.table_schema = :schema
                AND tc.constraint_type = 'PRIMARY KEY'
            ORDER BY tc.table_name, kcu.ordinal_position
        SQL);
        $pkStmt->execute(['schema' => $schema]);
        /** @var array<string, list<string>> $pksByTable */
        $pksByTable = [];

        foreach ($pkStmt->fetchAll() as $pkRow) {
            $pksByTable[(string) $pkRow['table_name']][] = (string) $pkRow['column_name'];
        }

        $idxStmt = $pdo->prepare(<<<'SQL'
            SELECT
                t.relname AS table_name,
                i.relname AS index_name,
                ix.indisunique AS is_unique,
                ix.indisprimary AS is_primary,
                (ix.indpred IS NOT NULL) AS is_partial,
                array_agg(a.attname ORDER BY array_position(ix.indkey, a.attnum)) AS column_names
            FROM pg_class t
            JOIN pg_namespace n ON n.oid = t.relnamespace
            JOIN pg_index ix ON t.oid = ix.indrelid
            JOIN pg_class i ON i.oid = ix.indexrelid
            JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = ANY(ix.indkey)
            WHERE n.nspname = :schema AND t.relkind IN ('r', 'p')
            GROUP BY t.relname, i.relname, ix.indisunique, ix.indisprimary, ix.indpred
            ORDER BY t.relname, i.relname
        SQL);
        $idxStmt->execute(['schema' => $schema]);
        /** @var array<string, list<array<string, mixed>>> $idxRowsByTable */
        $idxRowsByTable = [];

        foreach ($idxStmt->fetchAll() as $idxRow) {
            $idxRowsByTable[(string) $idxRow['table_name']][] = $idxRow;
        }

        $colStmt = $pdo->prepare(<<<'SQL'
            SELECT
                c.table_name,
                c.column_name,
                c.data_type,
                c.udt_name,
                c.character_maximum_length,
                c.numeric_precision,
                c.numeric_scale,
                c.is_nullable,
                c.column_default,
                pgd.description AS column_note
            FROM information_schema.columns c
            JOIN pg_class cls ON cls.relname = c.table_name AND cls.relkind IN ('r', 'p')
            JOIN pg_namespace ns ON ns.oid = cls.relnamespace AND ns.nspname = c.table_schema
            LEFT JOIN pg_description pgd ON pgd.objoid = cls.oid AND pgd.objsubid = c.ordinal_position
            WHERE c.table_schema = :schema
            ORDER BY c.table_name, c.ordinal_position
        SQL);
        $colStmt->execute(['schema' => $schema]);
        /** @var array<string, list<array<string, mixed>>> $colRowsByTable */
        $colRowsByTable = [];

        foreach ($colStmt->fetchAll() as $colRow) {
            $colRowsByTable[(string) $colRow['table_name']][] = $colRow;
        }

        $tables = [];
        $uniqueColumnMap = [];
        /** @var array<string, list<string>> $pkColumnMap */
        $pkColumnMap = [];
        $notNullColumnMap = [];

        foreach ($tableRows as $tableRow) {
            $tableName = (string) $tableRow['table_name'];

            if (! $includeSystemTables && in_array($tableName, self::SYSTEM_TABLES, true)) {
                continue;
            }

            $pks = $pksByTable[$tableName] ?? [];
            $pkColumnMap[$tableName] = $pks;
            $isCompositePk = count($pks) > 1;

            $singleUniqueCols = [];
            $indexes = [];

            foreach ($idxRowsByTable[$tableName] ?? [] as $idxRow) {
                if ((bool) $idxRow['is_primary']) {
                    continue;
                }

                $cols = $this->parsePostgresArray((string) $idxRow['column_names']);
                $isUnique = (bool) $idxRow['is_unique'] && ! (bool) $idxRow['is_partial'];

                if ($isUnique && count($cols) === 1) {
                    $singleUniqueCols[] = $cols[0];
                    $uniqueColumnMap[$tableName][] = $cols[0];
                } elseif ($includeIndexes && $cols !== []) {
                    $indexes[] = [
                        'columns' => $cols,
                        'unique' => $isUnique,
                        'pk' => false,
                        'name' => (string) $idxRow['index_name'],
                    ];
                }
            }

            if ($isCompositePk) {
                array_unshift($indexes, [
                    'columns' => $pks,
                    'unique' => false,
                    'pk' => true,
                    'name' => null,
                ]);
            }

            $columns = [];

            foreach ($colRowsByTable[$tableName] ?? [] as $colRow) {
                $colName = (string) $colRow['column_name'];
                $default = $colRow['column_default'] !== null ? (string) $colRow['column_default'] : null;
                $isIncrement = $default !== null && (str_contains($default, 'nextval(') || str_contains($default, 'identity'));
                $type = $this->formatPostgresColumnType($colRow);
                $inPk = in_array($colName, $pks, true);
                $isNotNull = $colRow['is_nullable'] === 'NO' || $inPk;
                $notNullColumnMap[$tableName][$colName] = $isNotNull;

                $columns[] = [
                    'name' => $colName,
                    'type' => $type,
                    'pk' => ! $isCompositePk && $inPk,
                    'not_null' => $isNotNull,
                    'unique' => in_array($colName, $singleUniqueCols, true),
                    'increment' => $isIncrement,
                    'default' => $isIncrement ? null : $this->cleanDefaultValue($default, $type),
                    'note' => $colRow['column_note'] !== null ? (string) $colRow['column_note'] : null,
                ];
            }

            $tables[] = [
                'name' => $tableName,
                'columns' => $columns,
                'indexes' => $indexes,
                'note' => $tableRow['table_note'] !== null ? (string) $tableRow['table_note'] : null,
            ];
        }

        $fkStmt = $pdo->prepare(<<<'SQL'
            SELECT
                tc.table_name AS from_table,
                kcu.column_name AS from_column,
                ccu.table_name AS to_table,
                ccu.column_name AS to_column,
                rc.delete_rule,
                rc.update_rule
            FROM information_schema.table_constraints tc
            JOIN information_schema.key_column_usage kcu
                ON tc.constraint_name = kcu.constraint_name
                AND tc.table_schema = kcu.table_schema
            JOIN information_schema.constraint_column_usage ccu
                ON ccu.constraint_name = tc.constraint_name
                AND ccu.table_schema = tc.table_schema
            JOIN information_schema.referential_constraints rc
                ON rc.constraint_name = tc.constraint_name
                AND rc.constraint_schema = tc.table_schema
            WHERE tc.table_schema = :schema AND tc.constraint_type = 'FOREIGN KEY'
            ORDER BY tc.table_name, kcu.column_name
        SQL);
        $fkStmt->execute(['schema' => $schema]);

        $references = [];
        $tableNameSet = array_fill_keys(array_column($tables, 'name'), true);

        foreach ($fkStmt->fetchAll() as $fkRow) {
            $fromTable = (string) $fkRow['from_table'];
            $toTable = (string) $fkRow['to_table'];

            if (! isset($tableNameSet[$fromTable]) || ! isset($tableNameSet[$toTable])) {
                continue;
            }

            $fromCol = (string) $fkRow['from_column'];
            $tablePks = $pkColumnMap[$fromTable] ?? [];
            $isOneToOne = in_array($fromCol, $uniqueColumnMap[$fromTable] ?? [], true)
                || (count($tablePks) === 1 && $tablePks[0] === $fromCol);
            $isNullable = ! ($notNullColumnMap[$fromTable][$fromCol] ?? true);

            $references[] = [
                'from_table' => $fromTable,
                'from_column' => $fromCol,
                'to_table' => $toTable,
                'to_column' => (string) $fkRow['to_column'],
                'cardinality' => $this->resolveReferenceCardinality($isOneToOne, $isNullable),
                'on_delete' => $this->normalizeFkAction((string) ($fkRow['delete_rule'] ?? '')),
                'on_update' => $this->normalizeFkAction((string) ($fkRow['update_rule'] ?? '')),
            ];
        }

        return [
            'enums' => $enums,
            'tables' => $tables,
            'references' => $references,
        ];
    }

    /**
     * @return array{
     *     enums: list<array{name: string, values: list<string>}>,
     *     tables: list<array{
     *         name: string,
     *         columns: list<array{
     *             name: string,
     *             type: string,
     *             pk: bool,
     *             not_null: bool,
     *             unique: bool,
     *             increment: bool,
     *             default: string|null,
     *             note: string|null,
     *         }>,
     *         indexes: list<array{columns: list<string>, unique: bool, pk: bool, name: string|null}>,
     *         note: string|null,
     *     }>,
     *     references: list<array{
     *         from_table: string,
     *         from_column: string,
     *         to_table: string,
     *         to_column: string,
     *         cardinality: string,
     *         on_delete: string|null,
     *         on_update: string|null,
     *     }>,
     * }
     */
    private function introspectMysql(PDO $pdo, string $schema, bool $includeSystemTables, bool $includeIndexes): array
    {
        $tablesStmt = $pdo->prepare(<<<'SQL'
            SELECT TABLE_NAME AS table_name, TABLE_COMMENT AS table_note
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = :schema AND TABLE_TYPE = 'BASE TABLE'
            ORDER BY TABLE_NAME
        SQL);
        $tablesStmt->execute(['schema' => $schema]);
        $tableRows = $tablesStmt->fetchAll();

        $idxStmt = $pdo->prepare(<<<'SQL'
            SELECT TABLE_NAME AS table_name, INDEX_NAME AS index_name, NON_UNIQUE AS non_unique, COLUMN_NAME AS column_name, SEQ_IN_INDEX AS seq
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = :schema
            ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX
        SQL);
        $idxStmt->execute(['schema' => $schema]);
        /** @var array<string, list<array<string, mixed>>> $idxRowsByTable */
        $idxRowsByTable = [];

        foreach ($idxStmt->fetchAll() as $idxRow) {
            $idxRowsByTable[(string) $idxRow['table_name']][] = $idxRow;
        }

        $colStmt = $pdo->prepare(<<<'SQL'
            SELECT TABLE_NAME AS table_name, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY, COLUMN_DEFAULT, EXTRA, COLUMN_COMMENT
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = :schema
            ORDER BY TABLE_NAME, ORDINAL_POSITION
        SQL);
        $colStmt->execute(['schema' => $schema]);
        /** @var array<string, list<array<string, mixed>>> $colRowsByTable */
        $colRowsByTable = [];

        foreach ($colStmt->fetchAll() as $colRow) {
            $colRowsByTable[(string) $colRow['table_name']][] = $colRow;
        }

        $tables = [];
        $uniqueColumnMap = [];
        /** @var array<string, list<string>> $pkColumnMap */
        $pkColumnMap = [];
        $notNullColumnMap = [];

        foreach ($tableRows as $tableRow) {
            $tableName = (string) $tableRow['table_name'];

            if (! $includeSystemTables && in_array($tableName, self::SYSTEM_TABLES, true)) {
                continue;
            }

            /** @var array<string, array{unique: bool, columns: list<string>}> $groupedIndexes */
            $groupedIndexes = [];
            $primaryCols = [];

            foreach ($idxRowsByTable[$tableName] ?? [] as $idxRow) {
                $idxName = (string) $idxRow['index_name'];

                if ($idxName === 'PRIMARY') {
                    $primaryCols[] = (string) $idxRow['column_name'];

                    continue;
                }

                $groupedIndexes[$idxName]['unique'] = (int) $idxRow['non_unique'] === 0;
                $groupedIndexes[$idxName]['columns'][] = (string) $idxRow['column_name'];
            }

            $isCompositePk = count($primaryCols) > 1;
            $singleUniqueCols = [];
            $indexes = [];

            foreach ($groupedIndexes as $idxName => $idxData) {
                if ($idxData['unique'] && count($idxData['columns']) === 1) {
                    $singleUniqueCols[] = $idxData['columns'][0];
                    $uniqueColumnMap[$tableName][] = $idxData['columns'][0];
                } elseif ($includeIndexes && $idxData['columns'] !== []) {
                    $indexes[] = [
                        'columns' => $idxData['columns'],
                        'unique' => $idxData['unique'],
                        'pk' => false,
                        'name' => $idxName,
                    ];
                }
            }

            if ($isCompositePk) {
                array_unshift($indexes, [
                    'columns' => $primaryCols,
                    'unique' => false,
                    'pk' => true,
                    'name' => null,
                ]);
            }

            $columns = [];
            $pks = [];

            foreach ($colRowsByTable[$tableName] ?? [] as $colRow) {
                $colName = (string) $colRow['COLUMN_NAME'];
                $isPk = $colRow['COLUMN_KEY'] === 'PRI' || in_array($colName, $primaryCols, true);

                if ($isPk) {
                    $pks[] = $colName;
                }

                $isIncrement = str_contains(strtolower((string) ($colRow['EXTRA'] ?? '')), 'auto_increment');
                $default = $colRow['COLUMN_DEFAULT'] !== null ? (string) $colRow['COLUMN_DEFAULT'] : null;
                $note = trim((string) ($colRow['COLUMN_COMMENT'] ?? ''));
                $colType = (string) $colRow['COLUMN_TYPE'];
                $isNotNull = $colRow['IS_NULLABLE'] === 'NO' || $isPk;
                $notNullColumnMap[$tableName][$colName] = $isNotNull;

                $columns[] = [
                    'name' => $colName,
                    'type' => $colType,
                    'pk' => ! $isCompositePk && $isPk,
                    'not_null' => $isNotNull,
                    'unique' => in_array($colName, $singleUniqueCols, true),
                    'increment' => $isIncrement,
                    'default' => $isIncrement ? null : $this->cleanDefaultValue($default, $colType),
                    'note' => $note !== '' ? $note : null,
                ];
            }

            $pkColumnMap[$tableName] = $primaryCols !== [] ? $primaryCols : $pks;
            $tableNote = trim((string) ($tableRow['table_note'] ?? ''));

            $tables[] = [
                'name' => $tableName,
                'columns' => $columns,
                'indexes' => $indexes,
                'note' => $tableNote !== '' ? $tableNote : null,
            ];
        }

        $fkStmt = $pdo->prepare(<<<'SQL'
            SELECT
                kcu.TABLE_NAME AS from_table,
                kcu.COLUMN_NAME AS from_column,
                kcu.REFERENCED_TABLE_NAME AS to_table,
                kcu.REFERENCED_COLUMN_NAME AS to_column,
                rc.DELETE_RULE AS delete_rule,
                rc.UPDATE_RULE AS update_rule
            FROM information_schema.KEY_COLUMN_USAGE kcu
            LEFT JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
                ON rc.CONSTRAINT_SCHEMA = kcu.TABLE_SCHEMA
                AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
            WHERE kcu.TABLE_SCHEMA = :schema AND kcu.REFERENCED_TABLE_NAME IS NOT NULL
            ORDER BY kcu.TABLE_NAME, kcu.COLUMN_NAME
        SQL);
        $fkStmt->execute(['schema' => $schema]);

        $references = [];
        $tableNameSet = array_fill_keys(array_column($tables, 'name'), true);

        foreach ($fkStmt->fetchAll() as $fkRow) {
            $fromTable = (string) $fkRow['from_table'];
            $toTable = (string) $fkRow['to_table'];

            if (! isset($tableNameSet[$fromTable]) || ! isset($tableNameSet[$toTable])) {
                continue;
            }

            $fromCol = (string) $fkRow['from_column'];
            $tablePks = $pkColumnMap[$fromTable] ?? [];
            $isOneToOne = in_array($fromCol, $uniqueColumnMap[$fromTable] ?? [], true)
                || (count($tablePks) === 1 && $tablePks[0] === $fromCol);
            $isNullable = ! ($notNullColumnMap[$fromTable][$fromCol] ?? true);

            $references[] = [
                'from_table' => $fromTable,
                'from_column' => $fromCol,
                'to_table' => $toTable,
                'to_column' => (string) $fkRow['to_column'],
                'cardinality' => $this->resolveReferenceCardinality($isOneToOne, $isNullable),
                'on_delete' => $this->normalizeFkAction((string) ($fkRow['delete_rule'] ?? '')),
                'on_update' => $this->normalizeFkAction((string) ($fkRow['update_rule'] ?? '')),
            ];
        }

        return [
            'enums' => [],
            'tables' => $tables,
            'references' => $references,
        ];
    }

    /**
     * @return array{
     *     enums: list<array{name: string, values: list<string>}>,
     *     tables: list<array{
     *         name: string,
     *         columns: list<array{
     *             name: string,
     *             type: string,
     *             pk: bool,
     *             not_null: bool,
     *             unique: bool,
     *             increment: bool,
     *             default: string|null,
     *             note: string|null,
     *         }>,
     *         indexes: list<array{columns: list<string>, unique: bool, pk: bool, name: string|null}>,
     *         note: string|null,
     *     }>,
     *     references: list<array{
     *         from_table: string,
     *         from_column: string,
     *         to_table: string,
     *         to_column: string,
     *         cardinality: string,
     *         on_delete: string|null,
     *         on_update: string|null,
     *     }>,
     * }
     */
    private function introspectSqlite(PDO $pdo, bool $includeSystemTables, bool $includeIndexes): array
    {
        $tableStmt = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
        $tableNames = $tableStmt !== false ? array_map(static fn (array $row): string => (string) $row['name'], $tableStmt->fetchAll()) : [];

        $tables = [];
        $rawReferences = [];
        $uniqueColumnMap = [];
        $pkColumnMap = [];
        $notNullColumnMap = [];

        foreach ($tableNames as $tableName) {
            if (! $includeSystemTables && in_array($tableName, self::SYSTEM_TABLES, true)) {
                continue;
            }

            $escapedTable = str_replace('"', '""', $tableName);

            $colStmt = $pdo->query("PRAGMA table_info(\"{$escapedTable}\")");
            $colRows = $colStmt !== false ? $colStmt->fetchAll() : [];
            /** @var array<int, string> $pkPositions */
            $pkPositions = [];

            foreach ($colRows as $colRow) {
                $pkOrder = (int) ($colRow['pk'] ?? 0);

                if ($pkOrder > 0) {
                    $pkPositions[$pkOrder] = (string) $colRow['name'];
                }
            }

            ksort($pkPositions);
            $pks = array_values($pkPositions);
            $pkColumnMap[$tableName] = $pks;
            $isCompositePk = count($pks) > 1;

            $idxListStmt = $pdo->query("PRAGMA index_list(\"{$escapedTable}\")");
            $singleUniqueCols = [];
            $indexes = [];

            if ($idxListStmt !== false) {
                foreach ($idxListStmt->fetchAll() as $idxRow) {
                    $idxName = (string) $idxRow['name'];

                    if (($idxRow['origin'] ?? '') === 'pk') {
                        continue;
                    }

                    $escapedIdx = str_replace('"', '""', $idxName);
                    $idxInfoStmt = $pdo->query("PRAGMA index_info(\"{$escapedIdx}\")");
                    $idxCols = [];

                    if ($idxInfoStmt !== false) {
                        foreach ($idxInfoStmt->fetchAll() as $infoRow) {
                            if (isset($infoRow['name'])) {
                                $idxCols[] = (string) $infoRow['name'];
                            }
                        }
                    }

                    $isPartial = (int) ($idxRow['partial'] ?? 0) === 1;
                    $isUnique = (int) ($idxRow['unique'] ?? 0) === 1 && ! $isPartial;

                    if ($isUnique && count($idxCols) === 1) {
                        $singleUniqueCols[] = $idxCols[0];
                        $uniqueColumnMap[$tableName][] = $idxCols[0];
                    } elseif ($includeIndexes && $idxCols !== []) {
                        $indexes[] = [
                            'columns' => $idxCols,
                            'unique' => $isUnique,
                            'pk' => false,
                            'name' => str_starts_with($idxName, 'sqlite_autoindex_') ? null : $idxName,
                        ];
                    }
                }
            }

            if ($isCompositePk) {
                array_unshift($indexes, [
                    'columns' => $pks,
                    'unique' => false,
                    'pk' => true,
                    'name' => null,
                ]);
            }

            $columns = [];

            foreach ($colRows as $colRow) {
                $colName = (string) $colRow['name'];
                $type = trim((string) ($colRow['type'] ?? ''));

                if ($type === '') {
                    $type = 'text';
                }

                $inPk = (int) ($colRow['pk'] ?? 0) > 0;
                $isSinglePk = ! $isCompositePk && $inPk;
                $isNotNull = (int) ($colRow['notnull'] ?? 0) === 1 || $inPk;
                $notNullColumnMap[$tableName][$colName] = $isNotNull;
                $isIntegerPk = $isSinglePk && strtoupper($type) === 'INTEGER';
                $default = $colRow['dflt_value'] !== null ? (string) $colRow['dflt_value'] : null;
                $normalizedType = strtolower($type);

                $columns[] = [
                    'name' => $colName,
                    'type' => $normalizedType,
                    'pk' => $isSinglePk,
                    'not_null' => $isNotNull,
                    'unique' => in_array($colName, $singleUniqueCols, true),
                    'increment' => $isIntegerPk,
                    'default' => $this->cleanDefaultValue($default, $normalizedType),
                    'note' => null,
                ];
            }

            $tables[] = [
                'name' => $tableName,
                'columns' => $columns,
                'indexes' => $indexes,
                'note' => null,
            ];

            $fkStmt = $pdo->query("PRAGMA foreign_key_list(\"{$escapedTable}\")");

            if ($fkStmt !== false) {
                foreach ($fkStmt->fetchAll() as $fkRow) {
                    $rawReferences[] = [
                        'from_table' => $tableName,
                        'from_column' => (string) $fkRow['from'],
                        'to_table' => (string) $fkRow['table'],
                        'to_column' => (string) ($fkRow['to'] ?? 'id'),
                        'on_delete' => $this->normalizeFkAction((string) ($fkRow['on_delete'] ?? '')),
                        'on_update' => $this->normalizeFkAction((string) ($fkRow['on_update'] ?? '')),
                    ];
                }
            }
        }

        $tableNameSet = array_fill_keys(array_column($tables, 'name'), true);
        $references = [];

        foreach ($rawReferences as $ref) {
            if (! isset($tableNameSet[$ref['from_table']]) || ! isset($tableNameSet[$ref['to_table']])) {
                continue;
            }

            $tablePks = $pkColumnMap[$ref['from_table']] ?? [];
            $isOneToOne = in_array($ref['from_column'], $uniqueColumnMap[$ref['from_table']] ?? [], true)
                || (count($tablePks) === 1 && $tablePks[0] === $ref['from_column']);
            $isNullable = ! ($notNullColumnMap[$ref['from_table']][$ref['from_column']] ?? true);

            $references[] = [
                'from_table' => $ref['from_table'],
                'from_column' => $ref['from_column'],
                'to_table' => $ref['to_table'],
                'to_column' => $ref['to_column'],
                'cardinality' => $this->resolveReferenceCardinality($isOneToOne, $isNullable),
                'on_delete' => $ref['on_delete'],
                'on_update' => $ref['on_update'],
            ];
        }

        return [
            'enums' => [],
            'tables' => $tables,
            'references' => $references,
        ];
    }

    /**
     * @param  array<string, mixed>  $colRow
     */
    private function formatPostgresColumnType(array $colRow): string
    {
        $dataType = strtolower((string) ($colRow['data_type'] ?? 'text'));
        $udtName = (string) ($colRow['udt_name'] ?? $dataType);

        if ($dataType === 'user-defined') {
            return $udtName;
        }

        if ($dataType === 'character varying') {
            return isset($colRow['character_maximum_length'])
                ? "varchar({$colRow['character_maximum_length']})"
                : 'varchar';
        }

        if ($dataType === 'character') {
            return isset($colRow['character_maximum_length'])
                ? "char({$colRow['character_maximum_length']})"
                : 'char';
        }

        if ($dataType === 'numeric') {
            $precision = $colRow['numeric_precision'] ?? null;
            $scale = $colRow['numeric_scale'] ?? null;

            if ($precision !== null && $scale !== null) {
                return "numeric({$precision},{$scale})";
            }

            if ($precision !== null) {
                return "numeric({$precision})";
            }
        }

        return match ($dataType) {
            'timestamp without time zone' => 'timestamp',
            'timestamp with time zone' => 'timestamptz',
            'double precision' => 'float8',
            'boolean' => 'boolean',
            'integer' => 'integer',
            'bigint' => 'bigint',
            'smallint' => 'smallint',
            'array' => ltrim($udtName, '_').'[]',
            default => $dataType,
        };
    }

    /**
     * @return list<string>
     */
    private function parsePostgresArray(string $pgArray): array
    {
        $trimmed = trim($pgArray, '{}');

        if ($trimmed === '') {
            return [];
        }

        $items = str_getcsv($trimmed, ',', '"', '\\');
        $result = [];

        foreach ($items as $item) {
            if ($item !== null && trim($item) !== '') {
                $result[] = trim($item);
            }
        }

        return $result;
    }

    private function resolveReferenceCardinality(bool $isOneToOne, bool $isNullable): string
    {
        if ($isOneToOne) {
            return $isNullable ? '-?' : '-';
        }

        return $isNullable ? '>?' : '>';
    }

    private function isNumericColumnType(string $columnType): bool
    {
        $normalized = strtolower(trim($columnType));

        if ($normalized === '') {
            return false;
        }

        return preg_match('/^(?:smallint|integer|bigint|tinyint|mediumint|int[248]?|float[48]?|double|real|numeric|decimal)\b/', $normalized) === 1;
    }

    private function cleanDefaultValue(?string $default, string $columnType = ''): ?string
    {
        if ($default === null) {
            return null;
        }

        $trimmed = trim($default);

        if ($trimmed === '' || strtoupper($trimmed) === 'NULL') {
            return null;
        }

        $cleaned = preg_replace('/::[a-zA-Z0-9_.\s"\[\]]+$/', '', $trimmed);
        $result = $cleaned !== null ? trim($cleaned) : $trimmed;

        if ($this->isNumericColumnType($columnType) && preg_match("/^'(-?\d+(?:\.\d+)?)'$/", $result, $matches) === 1) {
            return $matches[1];
        }

        if (preg_match("/^'(CURRENT_TIMESTAMP|CURRENT_DATE|CURRENT_TIME|LOCALTIMESTAMP|LOCALTIME)'$/i", $result, $matches) === 1) {
            return strtoupper($matches[1]);
        }

        return $result;
    }

    private function normalizeFkAction(string $action): ?string
    {
        $normalized = strtolower(trim($action));

        if ($normalized === '' || $normalized === 'no action') {
            return null;
        }

        return $normalized;
    }

    /**
     * @param  list<array{name: string, values: list<string>}>  $enums
     * @param  list<array{
     *     name: string,
     *     columns: list<array{
     *         name: string,
     *         type: string,
     *         pk: bool,
     *         not_null: bool,
     *         unique: bool,
     *         increment: bool,
     *         default: string|null,
     *         note: string|null,
     *     }>,
     *     indexes: list<array{columns: list<string>, unique: bool, pk: bool, name: string|null}>,
     *     note: string|null,
     * }>  $tables
     * @param  list<array{
     *     from_table: string,
     *     from_column: string,
     *     to_table: string,
     *     to_column: string,
     *     cardinality: string,
     *     on_delete: string|null,
     *     on_update: string|null,
     * }>  $references
     */
    private function renderDbml(
        string $driver,
        string $database,
        array $enums,
        array $tables,
        array $references,
    ): string {
        $lines = [
            '---',
            'diagram_type: erd',
            "title: \"{$database}\"",
            '---',
            '',
            "Project {$this->quoteIdentifier($database)} {",
            "  database_type: '{$driver}'",
            "  Note: 'Generated automatically from {$driver} database schema'",
            '}',
        ];

        foreach ($enums as $enum) {
            $lines[] = '';
            $lines[] = "Enum {$this->quoteIdentifier($enum['name'])} {";

            foreach ($enum['values'] as $value) {
                $lines[] = "  {$this->quoteIdentifier($value)}";
            }

            $lines[] = '}';
        }

        foreach ($tables as $table) {
            $lines[] = '';
            $lines[] = "Table {$this->quoteIdentifier($table['name'])} {";

            foreach ($table['columns'] as $column) {
                $settings = [];

                if ($column['pk']) {
                    $settings[] = 'pk';
                }

                if ($column['increment']) {
                    $settings[] = 'increment';
                }

                if ($column['not_null'] && ! $column['pk']) {
                    $settings[] = 'not null';
                }

                if ($column['unique']) {
                    $settings[] = 'unique';
                }

                if ($column['default'] !== null) {
                    $escapedDefault = $this->formatDefault($column['default']);
                    $settings[] = "default: {$escapedDefault}";
                }

                if ($column['note'] !== null) {
                    $settings[] = "note: '{$this->escapeSingleQuoted($column['note'])}'";
                }

                $type = preg_match('/\s/', $column['type']) === 1
                    ? "\"{$column['type']}\""
                    : $column['type'];

                $line = "  {$this->quoteIdentifier($column['name'])} {$type}";

                if ($settings !== []) {
                    $line .= ' ['.implode(', ', $settings).']';
                }

                $lines[] = $line;
            }

            if ($table['indexes'] !== []) {
                $lines[] = '';
                $lines[] = '  indexes {';

                foreach ($table['indexes'] as $index) {
                    $cols = count($index['columns']) === 1
                        ? $this->quoteIdentifier($index['columns'][0])
                        : '('.implode(', ', array_map($this->quoteIdentifier(...), $index['columns'])).')';

                    $idxSettings = [];

                    if ($index['pk']) {
                        $idxSettings[] = 'pk';
                    } elseif ($index['unique']) {
                        $idxSettings[] = 'unique';
                    }

                    if ($index['name'] !== null && $index['name'] !== '') {
                        $idxSettings[] = "name: '{$this->escapeSingleQuoted($index['name'])}'";
                    }

                    $idxLine = "    {$cols}";

                    if ($idxSettings !== []) {
                        $idxLine .= ' ['.implode(', ', $idxSettings).']';
                    }

                    $lines[] = $idxLine;
                }

                $lines[] = '  }';
            }

            if ($table['note'] !== null) {
                $lines[] = '';
                $lines[] = "  Note: '{$this->escapeSingleQuoted($table['note'])}'";
            }

            $lines[] = '}';
        }

        if ($references !== []) {
            $lines[] = '';

            foreach ($references as $ref) {
                $settings = [];

                if ($ref['on_delete'] !== null) {
                    $settings[] = "delete: {$ref['on_delete']}";
                }

                if ($ref['on_update'] !== null) {
                    $settings[] = "update: {$ref['on_update']}";
                }

                $refLine = "Ref: {$this->quoteIdentifier($ref['from_table'])}.{$this->quoteIdentifier($ref['from_column'])} {$ref['cardinality']} {$this->quoteIdentifier($ref['to_table'])}.{$this->quoteIdentifier($ref['to_column'])}";

                if ($settings !== []) {
                    $refLine .= ' ['.implode(', ', $settings).']';
                }

                $lines[] = $refLine;
            }
        }

        $lines[] = '';

        return implode("\n", $lines);
    }

    private function quoteIdentifier(string $identifier): string
    {
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $identifier) === 1) {
            return $identifier;
        }

        return '"'.str_replace('"', '\\"', $identifier).'"';
    }

    private function formatDefault(string $value): string
    {
        if (
            is_numeric($value)
            || in_array(strtolower($value), ['true', 'false', 'null'], true)
            || (str_starts_with($value, "'") && str_ends_with($value, "'"))
            || (str_starts_with($value, '`') && str_ends_with($value, '`'))
        ) {
            return $value;
        }

        if (
            str_contains($value, '(')
            || in_array(strtoupper($value), ['CURRENT_TIMESTAMP', 'CURRENT_DATE', 'CURRENT_TIME', 'LOCALTIMESTAMP', 'LOCALTIME'], true)
        ) {
            return "`{$value}`";
        }

        return "'{$this->escapeSingleQuoted($value)}'";
    }

    private function escapeSingleQuoted(string $value): string
    {
        return str_replace(['\\', "'", "\r", "\n"], ['\\\\', "\\'", ' ', ' '], $value);
    }
}
