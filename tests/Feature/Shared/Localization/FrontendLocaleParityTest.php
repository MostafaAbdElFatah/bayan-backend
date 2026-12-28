<?php

declare(strict_types=1);

use Illuminate\Support\Arr;

it('maintains identical JSON namespaces, normalized translation keys, and interpolation tokens across Arabic and English frontend locales', function (): void {
    $expectedFiles = [
        'answers.json',
        'auth.json',
        'categories.json',
        'comments.json',
        'common.json',
        'methodology.json',
        'questions.json',
        'validation.json',
    ];

    $localesRoot = resource_path('js/shared/lib/localization/locales');
    $enPath = "{$localesRoot}/en";
    $arPath = "{$localesRoot}/ar";

    $enFiles = array_values(array_filter(
        scandir($enPath) ?: [],
        static fn (string $file): bool => str_ends_with($file, '.json'),
    ));
    $arFiles = array_values(array_filter(
        scandir($arPath) ?: [],
        static fn (string $file): bool => str_ends_with($file, '.json'),
    ));

    sort($enFiles);
    sort($arFiles);

    expect($enFiles)->toBe($expectedFiles)
        ->and($arFiles)->toBe($expectedFiles);

    $normalizePluralKey = static fn (string $key): string => (string) preg_replace(
        '/(_(?:zero|one|two|few|many|other))$/',
        '',
        $key,
    );

    $extractPlaceholders = static function (string $template): array {
        preg_match_all('/\{\{\s*([a-zA-Z0-9_]+)(?:\s*,[^}]+)?\s*\}\}/', $template, $matches);
        $tokens = array_values(array_unique($matches[1]));
        sort($tokens);

        return $tokens;
    };

    foreach ($expectedFiles as $file) {
        /** @var array<string, mixed> $enDecoded */
        $enDecoded = json_decode((string) file_get_contents("{$enPath}/{$file}"), true, 512, JSON_THROW_ON_ERROR);
        /** @var array<string, mixed> $arDecoded */
        $arDecoded = json_decode((string) file_get_contents("{$arPath}/{$file}"), true, 512, JSON_THROW_ON_ERROR);

        $enDot = Arr::dot($enDecoded);
        $arDot = Arr::dot($arDecoded);

        $enNormalizedKeys = array_values(array_unique(array_map($normalizePluralKey, array_keys($enDot))));
        $arNormalizedKeys = array_values(array_unique(array_map($normalizePluralKey, array_keys($arDot))));

        sort($enNormalizedKeys);
        sort($arNormalizedKeys);

        expect($arNormalizedKeys)->toBe($enNormalizedKeys);

        foreach ($enDot as $rawKey => $enValue) {
            expect($enValue)->toBeString()->not->toBe('');
            $baseKey = $normalizePluralKey((string) $rawKey);

            // For non-plural keys, placeholders must match 1:1; for pluralized keys (_other), compare against _other in Arabic.
            if ($baseKey === $rawKey) {
                $arValue = $arDot[$rawKey] ?? null;
                expect($arValue)->toBeString()->not->toBe('');
                expect($extractPlaceholders((string) $arValue))->toBe($extractPlaceholders((string) $enValue));
            } elseif (str_ends_with((string) $rawKey, '_other')) {
                $arOtherValue = $arDot["{$baseKey}_other"] ?? null;
                expect($arOtherValue)->toBeString()->not->toBe('');
                expect($extractPlaceholders((string) $arOtherValue))->toBe($extractPlaceholders((string) $enValue));
            }
        }

        foreach ($arDot as $arValue) {
            expect($arValue)->toBeString()->not->toBe('');
        }
    }
});

it('removes legacy ARABIC_COPY, ENGLISH_COPY, QuestionsReaderCopy, and METHODOLOGY_LABELS objects from frontend source', function (): void {
    $legacyCopyFile = resource_path('js/features/questions/utils/questions-copy.ts');
    expect(is_file($legacyCopyFile))->toBeFalse();

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(resource_path('js'), FilesystemIterator::SKIP_DOTS),
    );

    $forbiddenIdentifiers = [
        'ARABIC_COPY',
        'ENGLISH_COPY',
        'QuestionsReaderCopy',
        'METHODOLOGY_LABELS',
    ];

    $violations = [];

    foreach ($iterator as $item) {
        if (! $item->isFile() || ! in_array($item->getExtension(), ['ts', 'tsx'], true)) {
            continue;
        }

        $contents = (string) file_get_contents($item->getPathname());

        foreach ($forbiddenIdentifiers as $identifier) {
            if (str_contains($contents, $identifier)) {
                $violations[] = "{$item->getPathname()} contains {$identifier}";
            }
        }
    }

    expect($violations)->toBe([]);
});
