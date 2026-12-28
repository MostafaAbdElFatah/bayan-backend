<?php

declare(strict_types=1);

namespace App\Shared\Services;

use App\Shared\Middleware\ResolveActiveLanguage;
use Illuminate\Http\Request;

/**
 * Extract the active language ID populated on request attributes by ResolveActiveLanguage.
 */
final class ActiveLanguageResolver
{
    /**
     * Resolve the active language ID from the incoming request, or null when missing/invalid.
     */
    public function resolve(Request $request): ?int
    {
        $active = $request->attributes->get(
            ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE,
        );

        $id = is_array($active) ? ($active['id'] ?? null) : null;

        return is_int($id) && $id > 0 ? $id : null;
    }

    /**
     * Resolve the full active language payload from the incoming request, or null when missing/invalid.
     *
     * @return array{id: int, code: string, name: string, direction: string, is_default: bool}|null
     */
    public function resolvePayload(Request $request): ?array
    {
        $active = $request->attributes->get(
            ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE,
        );

        if (
            ! is_array($active)
            || ! isset($active['id'], $active['code'], $active['name'], $active['direction'], $active['is_default'])
            || ! is_int($active['id'])
            || $active['id'] < 1
            || ! is_string($active['code'])
            || ! is_string($active['name'])
            || ! is_string($active['direction'])
            || ! is_bool($active['is_default'])
        ) {
            return null;
        }

        return [
            'id' => $active['id'],
            'code' => $active['code'],
            'name' => $active['name'],
            'direction' => $active['direction'],
            'is_default' => $active['is_default'],
        ];
    }
}
