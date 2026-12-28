<?php

declare(strict_types=1);

use App\Shared\Services\FeaturePageViewFinder;
use Illuminate\Filesystem\Filesystem;

describe('FeaturePageViewFinder', function (): void {
    it('maps multi-segment, nested, and single-segment Inertia page names to feature page candidates', function (): void {
        expect(FeaturePageViewFinder::candidateFeaturePaths('auth/login'))
            ->toBe(['auth/pages/login'])
            ->and(FeaturePageViewFinder::candidateFeaturePaths('questions/moderation/review'))
            ->toBe(['questions/pages/moderation/review'])
            ->and(FeaturePageViewFinder::candidateFeaturePaths('dashboard'))
            ->toBe([
                'dashboard/pages/dashboard',
                'dashboard/pages/index',
            ]);
    });

    it('rejects empty, path-traversal, and leaked /pages/ Inertia page names', function (string $invalidName): void {
        expect(fn () => FeaturePageViewFinder::candidateFeaturePaths($invalidName))
            ->toThrow(InvalidArgumentException::class);
    })->with([
        'empty string' => '',
        'slashes only' => '///',
        'path traversal' => 'auth/../users/profile',
        'leaked pages segment' => 'auth/pages/login',
        'root pages prefix' => 'pages/dashboard',
    ]);

    it('locates concrete feature TSX page files on disk', function (): void {
        $projectRoot = dirname(__DIR__, 3);
        $finder = new FeaturePageViewFinder(
            new Filesystem,
            ["{$projectRoot}/resources/js/features"],
            ['tsx', 'ts'],
        );

        expect($finder->find('auth/login'))
            ->toEndWith('resources/js/features/auth/pages/login.tsx')
            ->and($finder->find('dashboard'))
            ->toEndWith('resources/js/features/dashboard/pages/dashboard.tsx')
            ->and($finder->find('users/profile'))
            ->toEndWith('resources/js/features/users/pages/profile.tsx');
    });
});
