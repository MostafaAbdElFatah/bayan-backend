<?php

declare(strict_types=1);

namespace App\Shared\Services;

use Illuminate\View\FileViewFinder;
use InvalidArgumentException;

/**
 * Resolves canonical Inertia page names (e.g. `auth/login`, `dashboard`) to
 * feature-scoped React page files under `resources/js/features/<feature>/pages/**`.
 */
final class FeaturePageViewFinder extends FileViewFinder
{
    /**
     * Build ordered feature-relative candidate paths (without extension) for an Inertia page name.
     *
     * @return non-empty-list<string>
     */
    public static function candidateFeaturePaths(string $component): array
    {
        $normalized = trim($component, " \t\n\r\0\x0B/");

        if (
            $normalized === ''
            || str_contains($normalized, '..')
            || str_starts_with($normalized, 'pages/')
            || str_contains($normalized, '/pages/')
        ) {
            throw new InvalidArgumentException("Invalid Inertia page component name [{$component}].");
        }

        $firstSlashPosition = strpos($normalized, '/');

        if ($firstSlashPosition === false) {
            return [
                "{$normalized}/pages/{$normalized}",
                "{$normalized}/pages/index",
            ];
        }

        $featureName = substr($normalized, 0, $firstSlashPosition);
        $pagePath = substr($normalized, $firstSlashPosition + 1);

        if ($featureName === '' || $pagePath === '') {
            throw new InvalidArgumentException("Invalid Inertia page component name [{$component}].");
        }

        return ["{$featureName}/pages/{$pagePath}"];
    }

    /**
     * Resolve the project-relative Vite entry path for Blade `@vite(...)` chunk preloading.
     */
    public static function resolveViteEntryPath(string $component): string
    {
        $candidates = self::candidateFeaturePaths($component);

        foreach ($candidates as $candidate) {
            $relativePath = "resources/js/features/{$candidate}.tsx";

            if (is_file(base_path($relativePath))) {
                return $relativePath;
            }
        }

        return "resources/js/features/{$candidates[0]}.tsx";
    }

    /**
     * Get the fully-qualified filesystem location of the Inertia page component.
     *
     * @param  string  $view
     */
    public function find($view): string
    {
        if (isset($this->views[$view])) {
            return $this->views[$view];
        }

        $lastException = new InvalidArgumentException("Inertia page [{$view}] not found.");

        foreach (self::candidateFeaturePaths($view) as $candidate) {
            try {
                return $this->views[$view] = parent::find($candidate);
            } catch (InvalidArgumentException $exception) {
                $lastException = $exception;
            }
        }

        throw $lastException;
    }
}
