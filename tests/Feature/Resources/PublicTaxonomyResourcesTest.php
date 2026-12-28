<?php

declare(strict_types=1);

use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Categories\Resources\CategoryResource;
use App\Features\Languages\Models\Language;
use App\Features\Languages\Resources\LanguageResource;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Tags\Resources\TagResource;
use App\Shared\Middleware\ResolveActiveLanguage;
use Illuminate\Http\Request;

describe('LanguageResource, CategoryResource, and TagResource', function (): void {
    it('serializes a language resource according to the public API contract', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $request = Request::create('/api/v1/languages', 'GET');

        expect((new LanguageResource($arabic))->resolve($request))->toBe([
            'id' => $arabic->id,
            'code' => 'ar',
            'name' => 'العربية',
            'direction' => 'rtl',
            'is_default' => true,
        ]);
    });

    it('serializes hierarchical categories with only the active approved translation', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();

        $parent = Category::factory()->forQuestions()->create(['slug' => 'creed-and-faith']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $parent->id,
            'language_id' => $arabic->id,
            'name' => 'العقيدة والإيمان',
            'description' => 'وصف عربي',
        ]);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $parent->id,
            'language_id' => $english->id,
            'name' => 'Creed & Faith',
            'description' => 'English description',
        ]);

        $child = Category::factory()->forQuestions()->create([
            'parent_id' => $parent->id,
            'slug' => 'pending-child',
        ]);
        CategoryTranslation::factory()->pending()->create([
            'category_id' => $child->id,
            'language_id' => $english->id,
            'name' => 'Hidden Pending Draft',
        ]);

        $parent->load(['translations', 'children.translations']);

        $request = Request::create('/api/v1/categories?lang=en', 'GET');
        $request->attributes->set(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE, [
            'id' => $english->id,
            'code' => 'en',
            'name' => 'English',
            'direction' => 'ltr',
            'is_default' => false,
        ]);

        $resolved = (new CategoryResource($parent))->toArray($request);

        expect($resolved['slug'])->toBe('creed-and-faith')
            ->and($resolved['name'])->toBe('Creed & Faith')
            ->and($resolved['description'])->toBe('English description')
            ->and($resolved['children']->resolve($request))->toHaveCount(1)
            ->and($resolved['children']->resolve($request)[0]['name'])->toBeNull();
    });

    it('serializes tags using only the approved active-language translation without leaking drafts', function (): void {
        $english = Language::factory()->english()->create();
        $tag = Tag::factory()->create(['slug' => 'causality']);
        TagTranslation::factory()->pending()->create([
            'tag_id' => $tag->id,
            'language_id' => $english->id,
            'name' => 'Draft Name',
        ]);

        $tag->load('translations');

        $request = Request::create('/api/v1/tags?lang=en', 'GET');
        $request->attributes->set(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE, [
            'id' => $english->id,
            'code' => 'en',
            'name' => 'English',
            'direction' => 'ltr',
            'is_default' => false,
        ]);

        expect((new TagResource($tag))->resolve($request))->toBe([
            'id' => $tag->id,
            'slug' => 'causality',
            'name' => null,
        ]);

        TagTranslation::query()->where('tag_id', $tag->id)->delete();
        TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $english->id,
            'name' => 'Causality',
        ]);
        $tag->load('translations');

        expect((new TagResource($tag))->resolve($request))->toBe([
            'id' => $tag->id,
            'slug' => 'causality',
            'name' => 'Causality',
        ]);
    });
});
