<?php

declare(strict_types=1);

namespace App\Features\Auth\Resources;

use App\Shared\Enums\PermissionName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Permission;

final class PermissionResource extends JsonResource
{
    /**
     * Transform a `PermissionName` enum case or Spatie `Permission` model into a read-only catalog item.
     *
     * @return array{name: string, domain: string, label: string}
     */
    public function toArray(Request $request): array
    {
        $enumCase = $this->resolveEnumCase();
        $name = $enumCase !== null
            ? $enumCase->value
            : ($this->resource instanceof Permission ? (string) $this->resource->name : (string) $this->resource);

        $parts = explode('.', $name, 2);

        return [
            'name' => $name,
            'domain' => $parts[0] !== '' ? $parts[0] : 'general',
            'label' => $enumCase !== null ? $enumCase->label() : $name,
        ];
    }

    private function resolveEnumCase(): ?PermissionName
    {
        if ($this->resource instanceof PermissionName) {
            return $this->resource;
        }

        if ($this->resource instanceof Permission) {
            return PermissionName::tryFrom((string) $this->resource->name);
        }

        if (is_string($this->resource)) {
            return PermissionName::tryFrom($this->resource);
        }

        return null;
    }
}
