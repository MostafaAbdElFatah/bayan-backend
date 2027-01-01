<?php

declare(strict_types=1);

namespace App\Features\Versioning\Resources;

use App\Features\Users\Models\User;
use App\Features\Versioning\Models\VersionComment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin VersionComment
 */
final class VersionCommentResource extends JsonResource
{
    /**
     * Transform a typed editorial `VersionComment` record for authorized viewers.
     *
     * @return array{
     *     id: int,
     *     version_id: int,
     *     comment_type: string,
     *     body: string,
     *     author: array{id: int, name: string}|null,
     *     created_at: string|null,
     * }
     */
    public function toArray(Request $request): array
    {
        $author = $this->resource->relationLoaded('author')
            ? $this->resource->getRelation('author')
            : null;

        return [
            'id' => $this->id,
            'version_id' => $this->version_id,
            'comment_type' => $this->comment_type->wireValue(),
            'body' => $this->body,
            'author' => $author instanceof User ? [
                'id' => $author->id,
                'name' => $author->name,
            ] : null,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
