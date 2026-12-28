<?php

declare(strict_types=1);

use App\Shared\Services\FeaturePageViewFinder;
use Illuminate\Filesystem\Filesystem;

$projectRoot = dirname(__DIR__, 2);
$jsRoot = "{$projectRoot}/resources/js";
$cssRoot = "{$projectRoot}/resources/css";

/**
 * Recursively collect all files matching the allowed extensions inside a directory.
 *
 * @param  list<string>  $extensions
 * @return list<string>
 */
$collectFiles = static function (string $directory, array $extensions = ['ts', 'tsx']): array {
    if (! is_dir($directory)) {
        return [];
    }

    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $item) {
        if (! $item->isFile()) {
            continue;
        }

        if (in_array($item->getExtension(), $extensions, true)) {
            $files[] = $item->getPathname();
        }
    }

    sort($files);

    return $files;
};

/**
 * Extract all static, dynamic, and re-export module specifiers from a TypeScript/TSX source string.
 *
 * @return list<string>
 */
$extractImportSpecifiers = static function (string $source): array {
    preg_match_all(
        '/\b(?:import|export)\b[\s\S]*?\bfrom\s+[\'"]([^\'"]+)[\'"]|\bimport\s*\(\s*[\'"]([^\'"]+)[\'"]\s*\)/u',
        $source,
        $matches,
    );

    $specifiers = [];

    foreach ([$matches[1], $matches[2]] as $group) {
        foreach ($group as $specifier) {
            if ($specifier !== '') {
                $specifiers[] = $specifier;
            }
        }
    }

    return array_values(array_unique($specifiers));
};

/**
 * Resolve an internal `@/...` or relative `./...` specifier to an absolute file path inside `resources/js`.
 */
$resolveJsModulePath = static function (string $specifier, string $importerPath, string $jsRoot): ?string {
    if (str_starts_with($specifier, '@/')) {
        $candidateBase = $jsRoot.'/'.substr($specifier, 2);
    } elseif (str_starts_with($specifier, './') || str_starts_with($specifier, '../')) {
        $candidateBase = dirname($importerPath).'/'.$specifier;
    } else {
        return null;
    }

    $candidates = [
        $candidateBase,
        "{$candidateBase}.ts",
        "{$candidateBase}.tsx",
        "{$candidateBase}.d.ts",
        "{$candidateBase}/index.ts",
        "{$candidateBase}/index.tsx",
    ];

    foreach ($candidates as $candidate) {
        $real = realpath($candidate);

        if ($real !== false && is_file($real)) {
            return $real;
        }
    }

    return null;
};

test('resources/js contains only allowed top-level directories and isolates shared modules under shared/', function () use ($jsRoot): void {
    foreach (['pages', 'components', 'hooks', 'layouts', 'lib', 'types'] as $legacyRoot) {
        expect(is_dir("{$jsRoot}/{$legacyRoot}"))->toBeFalse();
    }

    $entries = scandir($jsRoot);
    expect($entries)->not->toBeFalse();

    $directories = array_values(array_filter(
        $entries,
        static fn (string $entry): bool => $entry !== '.' && $entry !== '..' && is_dir("{$jsRoot}/{$entry}"),
    ));

    sort($directories);

    expect($directories)->toBe([
        'actions',
        'app',
        'features',
        'routes',
        'shared',
        'wayfinder',
    ]);

    $sharedEntries = scandir("{$jsRoot}/shared");
    expect($sharedEntries)->not->toBeFalse();

    $sharedDirectories = array_values(array_filter(
        $sharedEntries,
        static fn (string $entry): bool => $entry !== '.' && $entry !== '..' && is_dir("{$jsRoot}/shared/{$entry}"),
    ));

    sort($sharedDirectories);

    expect($sharedDirectories)->toBe([
        'components',
        'constants',
        'hooks',
        'layouts',
        'lib',
        'types',
        'utils',
    ]);
})->group('architecture');

test('shared/components is organized strictly into the five component categories with zero loose root files', function () use ($jsRoot): void {
    $componentsRoot = "{$jsRoot}/shared/components";
    $entries = scandir($componentsRoot);
    expect($entries)->not->toBeFalse();

    $directories = [];
    $looseFiles = [];

    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $path = "{$componentsRoot}/{$entry}";

        if (is_dir($path)) {
            $directories[] = $entry;
        } elseif (is_file($path)) {
            $looseFiles[] = $entry;
        }
    }

    sort($directories);

    expect($looseFiles)->toBe([])
        ->and($directories)->toBe([
            'branding',
            'feedback',
            'layout',
            'navigation',
            'ui',
        ]);
})->group('architecture');

test('resources/js and resources/css contain zero empty directories', function () use ($projectRoot, $jsRoot, $cssRoot): void {
    $emptyDirectories = [];

    foreach ([$jsRoot, $cssRoot] as $rootDirectory) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($rootDirectory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $item) {
            if (! $item->isDir()) {
                continue;
            }

            $children = scandir($item->getPathname());

            if ($children === false || count(array_diff($children, ['.', '..'])) === 0) {
                $emptyDirectories[] = str_replace("{$projectRoot}/", '', $item->getPathname());
            }
        }
    }

    expect($emptyDirectories)->toBe([]);
})->group('architecture');

test('app.tsx, resolve-inertia-page.ts, app.blade.php, and config/inertia.php preserve clean Laravel Inertia page resolution', function () use ($projectRoot, $jsRoot): void {
    $appEntryContents = (string) file_get_contents("{$jsRoot}/app.tsx");
    $resolverContents = (string) file_get_contents("{$jsRoot}/app/inertia/resolve-inertia-page.ts");
    $bladeContents = (string) file_get_contents("{$projectRoot}/resources/views/app.blade.php");
    $inertiaConfigContents = (string) file_get_contents("{$projectRoot}/config/inertia.php");

    expect($appEntryContents)
        ->toContain('resolveInertiaPage(')
        ->toContain("'./features/*/pages/**/*.tsx'")
        ->and($resolverContents)
        ->toContain('resolvePageComponent(')
        ->toContain('./features/${normalizedName}/pages/${normalizedName}.tsx')
        ->toContain('./features/${featureName}/pages/${pagePath}.tsx')
        ->and($bladeContents)
        ->toContain('FeaturePageViewFinder::resolveViteEntryPath($page[\'component\'])')
        ->not->toContain('resources/js/pages/')
        ->and($inertiaConfigContents)
        ->toContain("resource_path('js/features')")
        ->not->toContain("resource_path('js/pages')");
})->group('architecture');

test('feature page files are concrete implementations and feature index.ts barrels never expose internal pages', function () use ($projectRoot, $jsRoot, $collectFiles, $extractImportSpecifiers): void {
    $featureDirectories = glob("{$jsRoot}/features/*", GLOB_ONLYDIR) ?: [];
    $pageFiles = [];
    $barrelPageLeaks = [];

    foreach ($featureDirectories as $featureDir) {
        $pageFiles = [...$pageFiles, ...$collectFiles("{$featureDir}/pages", ['tsx'])];
        $indexFile = "{$featureDir}/index.ts";
        expect(is_file($indexFile))->toBeTrue();

        foreach ($extractImportSpecifiers((string) file_get_contents($indexFile)) as $specifier) {
            if (
                str_starts_with($specifier, './pages/')
                || $specifier === './pages'
                || str_contains($specifier, '/pages/')
            ) {
                $barrelPageLeaks[] = str_replace("{$projectRoot}/", '', $indexFile)." -> {$specifier}";
            }
        }
    }

    expect($pageFiles)->not->toBeEmpty()
        ->and($barrelPageLeaks)->toBe([]);

    $wrapperViolations = [];

    foreach ($pageFiles as $pageFile) {
        $trimmed = trim((string) file_get_contents($pageFile));

        if (preg_match('/^export\s+\{[\s\S]*?\}\s+from\s+[\'"][^\'"]+[\'"];?$/u', $trimmed) === 1) {
            $wrapperViolations[] = str_replace("{$projectRoot}/", '', $pageFile);
        }
    }

    expect($wrapperViolations)->toBe([]);
})->group('architecture');

test('all Laravel Inertia render and Route::inertia calls use clean canonical names without /pages/ leakage', function () use ($projectRoot, $jsRoot, $collectFiles): void {
    $phpFiles = [
        ...$collectFiles("{$projectRoot}/app", ['php']),
        ...$collectFiles("{$projectRoot}/routes", ['php']),
    ];

    $finder = new FeaturePageViewFinder(
        new Filesystem,
        ["{$jsRoot}/features"],
        ['tsx', 'ts', 'jsx', 'js'],
    );

    $violations = [];
    $missingPages = [];

    foreach ($phpFiles as $phpFile) {
        $relativePath = str_replace("{$projectRoot}/", '', $phpFile);
        $contents = (string) file_get_contents($phpFile);

        preg_match_all('/Inertia::render\(\s*[\'"]([^\'"]+)[\'"]/u', $contents, $renderMatches);
        preg_match_all('/Route::inertia\(\s*[\'"][^\'"]+[\'"]\s*,\s*[\'"]([^\'"]+)[\'"]/u', $contents, $routeMatches);

        foreach ([...$renderMatches[1], ...$routeMatches[1]] as $pageName) {
            try {
                $candidates = FeaturePageViewFinder::candidateFeaturePaths($pageName);
            } catch (InvalidArgumentException) {
                $violations[] = "{$relativePath} -> {$pageName}";

                continue;
            }

            $featureName = strtok($candidates[0], '/');

            if ($featureName !== false && is_dir("{$jsRoot}/features/{$featureName}")) {
                try {
                    $finder->find($pageName);
                } catch (InvalidArgumentException) {
                    $missingPages[] = "{$relativePath} -> {$pageName}";
                }
            }
        }
    }

    expect($violations)->toBe([])
        ->and($missingPages)->toBe([]);
})->group('architecture');

test('shared layer never imports anything from features or app', function () use ($projectRoot, $jsRoot, $collectFiles, $extractImportSpecifiers, $resolveJsModulePath): void {
    $featuresRealRoot = realpath("{$jsRoot}/features");
    $appRealRoot = realpath("{$jsRoot}/app");
    $appEntryReal = realpath("{$jsRoot}/app.tsx");
    $violations = [];

    foreach ($collectFiles("{$jsRoot}/shared") as $filePath) {
        $relativePath = str_replace("{$projectRoot}/", '', $filePath);
        $specifiers = $extractImportSpecifiers((string) file_get_contents($filePath));

        foreach ($specifiers as $specifier) {
            if (
                str_starts_with($specifier, '@/features/')
                || $specifier === '@/features'
                || str_starts_with($specifier, '@/app/')
                || $specifier === '@/app'
            ) {
                $violations[] = "{$relativePath} -> {$specifier}";

                continue;
            }

            $resolved = $resolveJsModulePath($specifier, $filePath, $jsRoot);

            if ($resolved === null) {
                continue;
            }

            if (
                ($featuresRealRoot !== false && str_starts_with($resolved, "{$featuresRealRoot}/"))
                || ($appRealRoot !== false && str_starts_with($resolved, "{$appRealRoot}/"))
                || ($appEntryReal !== false && $resolved === $appEntryReal)
            ) {
                $violations[] = "{$relativePath} -> {$specifier}";
            }
        }
    }

    expect($violations)->toBe([]);
})->group('architecture');

test('features use relative imports internally, never import from app, and access other features strictly via public index.ts', function () use ($projectRoot, $jsRoot, $collectFiles, $extractImportSpecifiers, $resolveJsModulePath): void {
    $featureDirectories = glob("{$jsRoot}/features/*", GLOB_ONLYDIR) ?: [];
    expect($featureDirectories)->not->toBeEmpty();

    $featuresRealRoot = realpath("{$jsRoot}/features");
    $appRealRoot = realpath("{$jsRoot}/app");
    $appEntryReal = realpath("{$jsRoot}/app.tsx");
    $violations = [];

    foreach ($featureDirectories as $featureDir) {
        $featureName = basename($featureDir);
        $thisFeatureRealRoot = realpath($featureDir);
        expect(is_file("{$featureDir}/index.ts"))->toBeTrue();

        foreach ($collectFiles($featureDir) as $filePath) {
            $relativePath = str_replace("{$projectRoot}/", '', $filePath);
            $specifiers = $extractImportSpecifiers((string) file_get_contents($filePath));

            foreach ($specifiers as $specifier) {
                if (str_starts_with($specifier, '@/app/') || $specifier === '@/app') {
                    $violations[] = "{$relativePath} -> {$specifier} (features must not import from app/)";

                    continue;
                }

                if (preg_match('/^@\/features\/([a-z0-9-]+)(?:\/(.+))?$/u', $specifier, $match) === 1) {
                    $targetFeature = $match[1];
                    $subPath = $match[2] ?? null;

                    if ($targetFeature === $featureName) {
                        $violations[] = "{$relativePath} -> {$specifier} (intra-feature imports must be relative)";
                    } elseif ($subPath !== null) {
                        $violations[] = "{$relativePath} -> {$specifier} (cross-feature imports must use @/features/{$targetFeature})";
                    }

                    continue;
                }

                if (str_starts_with($specifier, './') || str_starts_with($specifier, '../')) {
                    $resolved = $resolveJsModulePath($specifier, $filePath, $jsRoot);

                    if ($resolved === null) {
                        continue;
                    }

                    if (
                        ($appRealRoot !== false && str_starts_with($resolved, "{$appRealRoot}/"))
                        || ($appEntryReal !== false && $resolved === $appEntryReal)
                    ) {
                        $violations[] = "{$relativePath} -> {$specifier} (relative escape into app/)";
                    } elseif (
                        $featuresRealRoot !== false
                        && $thisFeatureRealRoot !== false
                        && str_starts_with($resolved, "{$featuresRealRoot}/")
                        && ! str_starts_with($resolved, "{$thisFeatureRealRoot}/")
                    ) {
                        $violations[] = "{$relativePath} -> {$specifier} (relative cross-feature import forbidden)";
                    }
                }
            }
        }
    }

    expect($violations)->toBe([]);
})->group('architecture');

test('handwritten React frontend modules contain zero circular dependencies and zero broken internal imports', function () use ($projectRoot, $jsRoot, $collectFiles, $extractImportSpecifiers, $resolveJsModulePath): void {
    $handwrittenDirs = ['app', 'features', 'shared'];
    $collected = [realpath("{$jsRoot}/app.tsx") ?: null];

    foreach ($handwrittenDirs as $dir) {
        foreach ($collectFiles("{$jsRoot}/{$dir}") as $filePath) {
            $collected[] = realpath($filePath) ?: $filePath;
        }
    }

    $handwrittenFiles = array_values(array_unique(array_filter($collected)));
    $handwrittenSet = array_fill_keys($handwrittenFiles, true);

    /** @var array<string, list<string>> $graph */
    $graph = [];
    /** @var list<string> $brokenImports */
    $brokenImports = [];

    foreach ($handwrittenFiles as $filePath) {
        $edges = [];
        $specifiers = $extractImportSpecifiers((string) file_get_contents($filePath));

        foreach ($specifiers as $specifier) {
            $isInternalSpecifier = str_starts_with($specifier, '@/')
                || str_starts_with($specifier, './')
                || str_starts_with($specifier, '../');

            if (! $isInternalSpecifier) {
                continue;
            }

            $resolved = $resolveJsModulePath($specifier, $filePath, $jsRoot);

            if ($resolved === null) {
                $brokenImports[] = str_replace("{$projectRoot}/", '', $filePath)." -> {$specifier}";

                continue;
            }

            if (isset($handwrittenSet[$resolved]) && $resolved !== $filePath) {
                $edges[] = $resolved;
            }
        }

        $graph[$filePath] = array_values(array_unique($edges));
    }

    expect($brokenImports)->toBe([]);

    /** @var array<string, int> $state 0 = unvisited, 1 = visiting, 2 = visited */
    $state = [];
    /** @var list<string> $stack */
    $stack = [];
    /** @var list<string> $cycles */
    $cycles = [];

    $visit = static function (string $node) use (&$visit, &$graph, &$state, &$stack, &$cycles, $projectRoot): void {
        $state[$node] = 1;
        $stack[] = $node;

        foreach ($graph[$node] ?? [] as $neighbor) {
            $neighborState = $state[$neighbor] ?? 0;

            if ($neighborState === 0) {
                $visit($neighbor);
            } elseif ($neighborState === 1) {
                $cycleStartIndex = array_search($neighbor, $stack, true);
                $cycleNodes = array_slice($stack, $cycleStartIndex === false ? 0 : $cycleStartIndex);
                $cycleNodes[] = $neighbor;

                $cycles[] = implode(
                    ' -> ',
                    array_map(
                        static fn (string $path): string => str_replace("{$projectRoot}/", '', $path),
                        $cycleNodes,
                    ),
                );
            }
        }

        array_pop($stack);
        $state[$node] = 2;
    };

    foreach ($handwrittenFiles as $filePath) {
        if (($state[$filePath] ?? 0) === 0) {
            $visit($filePath);
        }
    }

    expect($cycles)->toBe([]);
})->group('architecture');
