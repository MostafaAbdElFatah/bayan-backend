<?php

declare(strict_types=1);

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
 * Extract all static and re-export module specifiers from a TypeScript/TSX source string.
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

test('resources/js contains only allowed top-level directories and zero legacy pages directory', function () use ($jsRoot): void {
    expect(is_dir("{$jsRoot}/pages"))->toBeFalse();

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
        'components',
        'features',
        'hooks',
        'layouts',
        'lib',
        'routes',
        'types',
        'wayfinder',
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

test('app.tsx, app.blade.php, and config/inertia.php resolve Inertia pages directly from resources/js/features/*/pages', function () use ($projectRoot, $jsRoot): void {
    $appEntryContents = (string) file_get_contents("{$jsRoot}/app.tsx");
    $bladeContents = (string) file_get_contents("{$projectRoot}/resources/views/app.blade.php");
    $inertiaConfigContents = (string) file_get_contents("{$projectRoot}/config/inertia.php");

    expect($appEntryContents)
        ->toContain('resolvePageComponent(')
        ->toContain('`./features/${name}.tsx`')
        ->toContain("'./features/**/pages/**/*.tsx'")
        ->and($bladeContents)
        ->toContain('"resources/js/features/{$page[\'component\']}.tsx"')
        ->not->toContain('resources/js/pages/')
        ->and($inertiaConfigContents)
        ->toContain("resource_path('js/features')")
        ->not->toContain("resource_path('js/pages')");
})->group('architecture');

test('feature page files are concrete page implementations and never wrapper re-exports', function () use ($projectRoot, $jsRoot, $collectFiles): void {
    $featureDirectories = glob("{$jsRoot}/features/*", GLOB_ONLYDIR) ?: [];
    $pageFiles = [];

    foreach ($featureDirectories as $featureDir) {
        $pageFiles = [...$pageFiles, ...$collectFiles("{$featureDir}/pages", ['tsx'])];
    }

    expect($pageFiles)->not->toBeEmpty();

    $wrapperViolations = [];

    foreach ($pageFiles as $pageFile) {
        $trimmed = trim((string) file_get_contents($pageFile));

        if (preg_match('/^export\s+\{[\s\S]*?\}\s+from\s+[\'"][^\'"]+[\'"];?$/u', $trimmed) === 1) {
            $wrapperViolations[] = str_replace("{$projectRoot}/", '', $pageFile);
        }
    }

    expect($wrapperViolations)->toBe([]);
})->group('architecture');

test('all Laravel Inertia render and Route::inertia calls use feature/pages/page convention', function () use ($projectRoot, $jsRoot, $collectFiles): void {
    $phpFiles = [
        ...$collectFiles("{$projectRoot}/app", ['php']),
        ...$collectFiles("{$projectRoot}/routes", ['php']),
    ];

    $violations = [];
    $missingPages = [];

    foreach ($phpFiles as $phpFile) {
        $relativePath = str_replace("{$projectRoot}/", '', $phpFile);
        $contents = (string) file_get_contents($phpFile);

        preg_match_all('/Inertia::render\(\s*[\'"]([^\'"]+)[\'"]/u', $contents, $renderMatches);
        preg_match_all('/Route::inertia\(\s*[\'"][^\'"]+[\'"]\s*,\s*[\'"]([^\'"]+)[\'"]/u', $contents, $routeMatches);

        foreach ([...$renderMatches[1], ...$routeMatches[1]] as $pageName) {
            if (preg_match('/^([a-z0-9-]+)\/pages\/([a-z0-9-\/]+)$/u', $pageName, $parts) !== 1) {
                $violations[] = "{$relativePath} -> {$pageName}";

                continue;
            }

            $featureName = $parts[1];

            if (is_dir("{$jsRoot}/features/{$featureName}") && ! is_file("{$jsRoot}/features/{$pageName}.tsx")) {
                $missingPages[] = "{$relativePath} -> resources/js/features/{$pageName}.tsx";
            }
        }
    }

    expect($violations)->toBe([])
        ->and($missingPages)->toBe([]);
})->group('architecture');

test('shared top-level directories never import from features or app', function () use ($projectRoot, $jsRoot, $collectFiles, $extractImportSpecifiers): void {
    $sharedDirectories = ['components', 'hooks', 'layouts', 'lib', 'types'];
    $violations = [];

    foreach ($sharedDirectories as $sharedDirectory) {
        foreach ($collectFiles("{$jsRoot}/{$sharedDirectory}") as $filePath) {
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
                }
            }
        }
    }

    expect($violations)->toBe([]);
})->group('architecture');

test('features never import from app and only access other features via their public index.ts API', function () use ($projectRoot, $jsRoot, $collectFiles, $extractImportSpecifiers): void {
    $featureDirectories = glob("{$jsRoot}/features/*", GLOB_ONLYDIR) ?: [];
    expect($featureDirectories)->not->toBeEmpty();

    $violations = [];

    foreach ($featureDirectories as $featureDir) {
        $featureName = basename($featureDir);
        expect(is_file("{$featureDir}/index.ts"))->toBeTrue();

        foreach ($collectFiles($featureDir) as $filePath) {
            $relativePath = str_replace("{$projectRoot}/", '', $filePath);
            $specifiers = $extractImportSpecifiers((string) file_get_contents($filePath));

            foreach ($specifiers as $specifier) {
                if (str_starts_with($specifier, '@/app/') || $specifier === '@/app') {
                    $violations[] = "{$relativePath} -> {$specifier}";

                    continue;
                }

                if (preg_match('/^@\/features\/([a-z0-9-]+)(?:\/(.+))?$/u', $specifier, $match) === 1) {
                    $targetFeature = $match[1];
                    $subPath = $match[2] ?? null;

                    if ($targetFeature !== $featureName && $subPath !== null && $subPath !== 'index') {
                        $violations[] = "{$relativePath} -> {$specifier} (must use @/features/{$targetFeature})";
                    }
                }
            }
        }
    }

    expect($violations)->toBe([]);
})->group('architecture');

test('handwritten React frontend modules contain zero circular dependencies', function () use ($projectRoot, $jsRoot, $collectFiles, $extractImportSpecifiers, $resolveJsModulePath): void {
    $handwrittenDirs = ['app', 'components', 'features', 'hooks', 'layouts', 'lib', 'types'];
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

    foreach ($handwrittenFiles as $filePath) {
        $edges = [];
        $specifiers = $extractImportSpecifiers((string) file_get_contents($filePath));

        foreach ($specifiers as $specifier) {
            $resolved = $resolveJsModulePath($specifier, $filePath, $jsRoot);

            if ($resolved !== null && isset($handwrittenSet[$resolved]) && $resolved !== $filePath) {
                $edges[] = $resolved;
            }
        }

        $graph[$filePath] = array_values(array_unique($edges));
    }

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

test('resources/css/styles contains only allowed modular CSS layer directories and zero empty stylesheets', function () use ($projectRoot, $cssRoot, $collectFiles): void {
    $stylesRoot = "{$cssRoot}/styles";
    expect(is_dir($stylesRoot))->toBeTrue();

    $allowedLayerDirs = ['base', 'components', 'layout', 'pages', 'tokens', 'utilities', 'vendor'];
    $entries = scandir($stylesRoot);
    expect($entries)->not->toBeFalse();

    $actualLayerDirs = array_values(array_filter(
        $entries,
        static fn (string $entry): bool => $entry !== '.' && $entry !== '..' && is_dir("{$stylesRoot}/{$entry}"),
    ));

    sort($actualLayerDirs);

    expect(array_diff($actualLayerDirs, $allowedLayerDirs))->toBe([]);

    $cssFiles = $collectFiles($cssRoot, ['css']);
    expect($cssFiles)->not->toBeEmpty();

    $emptyCssFiles = [];

    foreach ($cssFiles as $cssFile) {
        $stripped = trim((string) preg_replace('/\/\*[\s\S]*?\*\//u', '', (string) file_get_contents($cssFile)));

        if ($stripped === '') {
            $emptyCssFiles[] = str_replace("{$projectRoot}/", '', $cssFile);
        }
    }

    expect($emptyCssFiles)->toBe([]);
})->group('architecture');

test('resources/css/app.css declares deterministic cascade layer order and imports every modular stylesheet', function () use ($projectRoot, $cssRoot, $collectFiles): void {
    $entryPath = "{$cssRoot}/app.css";
    expect(is_file($entryPath))->toBeTrue();

    $entryContents = (string) file_get_contents($entryPath);

    expect($entryContents)->toMatch(
        '/@layer\s+reset,\s*theme,\s*tokens,(?:\s*vendor,)?\s*base,\s*layout,\s*components,\s*pages,\s*utilities\s*;/u',
    );

    preg_match_all('/@import\s+[\'"]\.\/([^\'"]+\.css)[\'"]/u', $entryContents, $importMatches);
    $importedRelativePaths = array_map(
        static fn (string $rel): string => "resources/css/{$rel}",
        $importMatches[1],
    );
    sort($importedRelativePaths);

    $modularCssFiles = array_map(
        static fn (string $abs): string => str_replace("{$projectRoot}/", '', $abs),
        $collectFiles("{$cssRoot}/styles", ['css']),
    );
    sort($modularCssFiles);

    expect($importedRelativePaths)->toBe($modularCssFiles);
})->group('architecture');

test('primitive CSS color tokens are strictly encapsulated within primitive and semantic token files', function () use ($projectRoot, $cssRoot, $jsRoot, $collectFiles): void {
    $allowedPrimitiveFiles = [
        'resources/css/styles/tokens/primitives.css',
        'resources/css/styles/tokens/semantic-light.css',
        'resources/css/styles/tokens/semantic-dark.css',
    ];

    $filesToScan = [
        ...$collectFiles($cssRoot, ['css']),
        ...$collectFiles("{$jsRoot}/app", ['ts', 'tsx']),
        ...$collectFiles("{$jsRoot}/components", ['ts', 'tsx']),
        ...$collectFiles("{$jsRoot}/features", ['ts', 'tsx']),
        ...$collectFiles("{$jsRoot}/hooks", ['ts', 'tsx']),
        ...$collectFiles("{$jsRoot}/layouts", ['ts', 'tsx']),
        ...$collectFiles("{$jsRoot}/lib", ['ts', 'tsx']),
    ];

    $violations = [];

    foreach ($filesToScan as $filePath) {
        $relativePath = str_replace("{$projectRoot}/", '', $filePath);

        if (in_array($relativePath, $allowedPrimitiveFiles, true)) {
            continue;
        }

        $strippedComments = (string) preg_replace('/\/\*[\s\S]*?\*\//u', '', (string) file_get_contents($filePath));

        if (str_contains($strippedComments, '--primitive-')) {
            $violations[] = $relativePath;
        }
    }

    expect($violations)->toBe([]);
})->group('architecture');
