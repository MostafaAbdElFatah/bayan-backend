<?php

declare(strict_types=1);

use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Categories\Resources\CategoryResource;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Tags\Resources\TagResource;
use App\Shared\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

it('selects only the approved translation matching the explicit active language ID', function (): void {
    $tag = new Tag(['slug' => 'causality']);
    $tag->id = 10;

    $pendingEn = new TagTranslation(['language_id' => 2, 'name' => 'Pending EN', 'status' => ContentStatus::Pending]);
    $approvedAr = new TagTranslation(['language_id' => 1, 'name' => 'السببية', 'status' => ContentStatus::Approved]);
    $approvedEn = new TagTranslation(['language_id' => 2, 'name' => 'Causality', 'status' => ContentStatus::Approved]);

    $tag->setRelation('translations', new Collection([$pendingEn, $approvedAr, $approvedEn]));

    $request = Request::create('/api/v1/tags');

    $englishPayload = (new TagResource($tag, activeLanguageId: 2))->toArray($request);
    $arabicPayload = (new TagResource($tag, activeLanguageId: 1))->toArray($request);

    expect($englishPayload['name'])->toBe('Causality')
        ->and($arabicPayload['name'])->toBe('السببية');
});

it('never returns pending or rejected translations when matching language is unapproved', function (): void {
    $tag = new Tag(['slug' => 'draft-topic']);
    $tag->id = 11;

    $rejectedEn = new TagTranslation(['language_id' => 2, 'name' => 'Rejected EN', 'status' => ContentStatus::Rejected]);
    $pendingFr = new TagTranslation(['language_id' => 3, 'name' => 'Pending FR', 'status' => ContentStatus::Pending]);

    $tag->setRelation('translations', new Collection([$rejectedEn, $pendingFr]));

    $payload = (new TagResource($tag, activeLanguageId: 2))->toArray(Request::create('/api/v1/tags'));

    expect($payload['name'])->toBeNull();
});

it('falls back to the first approved translation when no active language ID is provided', function (): void {
    $tag = new Tag(['slug' => 'epistemology']);
    $tag->id = 12;

    $pending = new TagTranslation(['language_id' => 1, 'name' => 'Pending', 'status' => ContentStatus::Pending]);
    $approved = new TagTranslation(['language_id' => 2, 'name' => 'Epistemology', 'status' => ContentStatus::Approved]);

    $tag->setRelation('translations', new Collection([$pending, $approved]));

    $payload = (new TagResource($tag, activeLanguageId: null))->toArray(Request::create('/api/v1/tags'));

    expect($payload['name'])->toBe('Epistemology');
});

it('returns null without querying when translations relationship is not loaded', function (): void {
    $tag = new Tag(['slug' => 'unloaded']);
    $tag->id = 13;

    $payload = (new TagResource($tag, activeLanguageId: 1))->toArray(Request::create('/api/v1/tags'));

    expect($payload['name'])->toBeNull();
});

it('propagates the explicit active language ID to collections and nested resources', function (): void {
    $parent = new Category(['slug' => 'creed', 'type' => CategoryType::Question]);
    $parent->id = 1;
    $parent->setRelation('translations', new Collection([
        new CategoryTranslation(['language_id' => 1, 'name' => 'العقيدة', 'description' => 'وصف', 'status' => ContentStatus::Approved]),
        new CategoryTranslation(['language_id' => 2, 'name' => 'Creed', 'description' => 'Desc', 'status' => ContentStatus::Approved]),
    ]));

    $child = new Category(['parent_id' => 1, 'slug' => 'existence', 'type' => CategoryType::Question]);
    $child->id = 2;
    $child->setRelation('translations', new Collection([
        new CategoryTranslation(['language_id' => 1, 'name' => 'وجود الله', 'description' => 'وصف فرعي', 'status' => ContentStatus::Approved]),
        new CategoryTranslation(['language_id' => 2, 'name' => 'Existence of God', 'description' => 'Child desc', 'status' => ContentStatus::Approved]),
    ]));

    $parent->setRelation('children', new Collection([$child]));

    $request = Request::create('/api/v1/categories');
    $response = CategoryResource::collectionForLanguage(new Collection([$parent]), activeLanguageId: 2)
        ->resolve($request);
    $children = $response[0]['children']->resolve($request);

    expect($response)->toHaveCount(1)
        ->and($response[0]['name'])->toBe('Creed')
        ->and($children[0]['name'])->toBe('Existence of God');
});
