<?php

declare(strict_types=1);

use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Categories\Resources\CategoryResource;
use App\Features\Languages\Models\Language;
use App\Features\Languages\Resources\LanguageResource;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Tags\Resources\TagResource;
use App\Shared\Middleware\ResolveActiveLanguage;
use App\Shared\Resources\Concerns\ResolvesApprovedTranslations;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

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

    it('serializes hierarchical categories recursively with only the active approved translation and zero extra queries', function (): void {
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

        $pendingChild = Category::factory()->forQuestions()->create([
            'parent_id' => $parent->id,
            'slug' => 'pending-child',
        ]);
        CategoryTranslation::factory()->pending()->create([
            'category_id' => $pendingChild->id,
            'language_id' => $english->id,
            'name' => 'Hidden Pending Draft',
        ]);

        $approvedChild = Category::factory()->forQuestions()->create([
            'parent_id' => $parent->id,
            'slug' => 'approved-child',
        ]);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $approvedChild->id,
            'language_id' => $english->id,
            'name' => 'Existence of God',
            'description' => 'Child description',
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

        DB::enableQueryLog();
        DB::flushQueryLog();

        $resolved = (new CategoryResource($parent))->response($request)->getData(true)['data'];
        $queries = DB::getQueryLog();

        DB::disableQueryLog();

        expect($queries)->toBe([])
            ->and($resolved['id'])->toBe($parent->id)
            ->and($resolved['parent_id'])->toBeNull()
            ->and($resolved['type'])->toBe($parent->type->value)
            ->and($resolved['slug'])->toBe('creed-and-faith')
            ->and($resolved['name'])->toBe('Creed & Faith')
            ->and($resolved['description'])->toBe('English description')
            ->and($resolved['children'])->toHaveCount(2)
            ->and($resolved['children'][0]['slug'])->toBe('pending-child')
            ->and($resolved['children'][0]['name'])->toBeNull()
            ->and($resolved['children'][1]['slug'])->toBe('approved-child')
            ->and($resolved['children'][1]['name'])->toBe('Existence of God')
            ->and($resolved['children'][1]['description'])->toBe('Child description');
    });

    it('omits children and returns null translation fields without querying when relations are not loaded', function (): void {
        $english = Language::factory()->english()->create();
        $category = Category::factory()->forQuestions()->create(['slug' => 'unloaded-category']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $category->id,
            'language_id' => $english->id,
            'name' => 'Should Not Lazy Load',
        ]);

        $request = Request::create('/api/v1/categories?lang=en', 'GET');
        $request->attributes->set(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE, [
            'id' => $english->id,
            'code' => 'en',
            'name' => 'English',
            'direction' => 'ltr',
            'is_default' => false,
        ]);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $resolved = (new CategoryResource($category))->resolve($request);
        $queries = DB::getQueryLog();

        DB::disableQueryLog();

        expect($queries)->toBe([])
            ->and($resolved)->toBe([
                'id' => $category->id,
                'parent_id' => null,
                'type' => $category->type->value,
                'slug' => 'unloaded-category',
                'name' => null,
                'description' => null,
            ])
            ->and($resolved)->not->toHaveKey('children');
    });

    it('serializes tags using only the approved active-language translation without leaking drafts or extra queries', function (): void {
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
        TagTranslation::factory()->rejected()->create([
            'tag_id' => $tag->id,
            'language_id' => $english->id,
            'name' => 'Rejected Name',
        ]);
        $tag->load('translations');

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

        DB::enableQueryLog();
        DB::flushQueryLog();

        $resolved = (new TagResource($tag))->resolve($request);
        $queries = DB::getQueryLog();

        DB::disableQueryLog();

        expect($queries)->toBe([])
            ->and($resolved)->toBe([
                'id' => $tag->id,
                'slug' => 'causality',
                'name' => 'Causality',
            ]);
    });

    it('returns the first approved translation when no valid active language attribute is present', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();
        $tag = Tag::factory()->create(['slug' => 'epistemology']);

        TagTranslation::factory()->pending()->create([
            'tag_id' => $tag->id,
            'language_id' => $arabic->id,
            'name' => 'مسودة',
        ]);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $english->id,
            'name' => 'Epistemology',
        ]);

        $tag->load('translations');

        $missingRequest = Request::create('/api/v1/tags', 'GET');
        $invalidRequest = Request::create('/api/v1/tags', 'GET');
        $invalidRequest->attributes->set(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE, ['id' => 0]);

        expect((new TagResource($tag))->resolve($missingRequest)['name'])->toBe('Epistemology')
            ->and((new TagResource($tag))->resolve($invalidRequest)['name'])->toBe('Epistemology');
    });

    it('returns null when an active language has no approved translation or translations are unloaded', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();
        $tag = Tag::factory()->create(['slug' => 'ontology']);

        TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $arabic->id,
            'name' => 'الأنطولوجيا',
        ]);

        $request = Request::create('/api/v1/tags?lang=en', 'GET');
        $request->attributes->set(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE, [
            'id' => $english->id,
            'code' => 'en',
            'name' => 'English',
            'direction' => 'ltr',
            'is_default' => false,
        ]);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $unloadedResult = (new TagResource($tag))->resolve($request);
        $unloadedQueries = DB::getQueryLog();

        DB::disableQueryLog();

        expect($unloadedQueries)->toBe([])
            ->and($unloadedResult['name'])->toBeNull();

        $tag->load('translations');

        expect((new TagResource($tag))->resolve($request)['name'])->toBeNull();
    });

    it('works generically with other translation models via ResolvesApprovedTranslations', function (): void {
        $english = Language::factory()->english()->create();
        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $english->id,
            'title' => 'Generic Translation Title',
        ]);

        $question->load('translations');

        $resource = new class($question) extends JsonResource
        {
            use ResolvesApprovedTranslations;

            /**
             * @return array{title: string|null}
             */
            public function toArray(Request $request): array
            {
                $translation = $this->resolveApprovedTranslation($request);

                return [
                    'title' => $translation instanceof QuestionTranslation ? $translation->title : null,
                ];
            }
        };

        $request = Request::create('/api/v1/questions?lang=en', 'GET');
        $request->attributes->set(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE, [
            'id' => $english->id,
            'code' => 'en',
            'name' => 'English',
            'direction' => 'ltr',
            'is_default' => false,
        ]);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $resolved = $resource->resolve($request);
        $queries = DB::getQueryLog();

        DB::disableQueryLog();

        expect($queries)->toBe([])
            ->and($resolved)->toBe(['title' => 'Generic Translation Title']);
    });
});
