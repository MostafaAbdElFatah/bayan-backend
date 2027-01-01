<?php

declare(strict_types=1);

use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Questions\Models\RelatedQuestion;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('Hierarchical categories, multilingual tags, and canonical bidirectional related questions', function (): void {
    it('manages categories with translation Version lineage while blocking parent-child cycles, type mismatches, and non-leaf deletions', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();

        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();

        $rootPayload = [
            'slug' => 'epistemology',
            'type' => CategoryType::Question->value,
            'parent_id' => null,
            'translations' => [
                [
                    'language_id' => $arabic->id,
                    'name' => 'نظرية المعرفة',
                    'description' => 'مباحث مصادر المعرفة',
                ],
                [
                    'language_id' => $english->id,
                    'name' => 'Epistemology',
                    'description' => 'Foundations of knowledge',
                ],
            ],
        ];

        $this->postJson('/api/v1/admin/categories', $rootPayload)->assertUnauthorized();
        $this->actingAs($reviewer)->postJson('/api/v1/admin/categories', $rootPayload)->assertForbidden();

        $rootResponse = $this->actingAs($admin)
            ->postJson('/api/v1/admin/categories', $rootPayload)
            ->assertCreated()
            ->assertJsonPath('data.slug', 'epistemology')
            ->assertJsonPath('data.type', CategoryType::Question->value);

        $rootId = (int) $rootResponse->json('data.id');
        $rootTranslations = CategoryTranslation::query()->where('category_id', $rootId)->get();

        expect($rootTranslations)->toHaveCount(2);

        foreach ($rootTranslations as $translation) {
            expect(
                Version::query()
                    ->where('versionable_type', 'category_translation')
                    ->where('versionable_id', $translation->id)
                    ->where('version_number', 1)
                    ->where('status', VersionStatus::Approved->value)
                    ->exists(),
            )->toBeTrue();
        }

        // Create child and grandchild categories under root.
        $childId = (int) $this->actingAs($admin)
            ->postJson('/api/v1/admin/categories', [
                'slug' => 'rational-proofs',
                'type' => CategoryType::Question->value,
                'parent_id' => $rootId,
                'translations' => [
                    ['language_id' => $arabic->id, 'name' => 'الأدلة العقلية'],
                ],
            ])
            ->assertCreated()
            ->json('data.id');

        $grandchildId = (int) $this->actingAs($admin)
            ->postJson('/api/v1/admin/categories', [
                'slug' => 'causality-principle',
                'type' => CategoryType::Question->value,
                'parent_id' => $childId,
                'translations' => [
                    ['language_id' => $arabic->id, 'name' => 'مبدأ السببية'],
                ],
            ])
            ->assertCreated()
            ->json('data.id');

        // Self-cycle (root -> root) and ancestor cycle (root -> grandchild) are rejected with 422.
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/categories/{$rootId}", [
                'parent_id' => $rootId,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/categories/{$rootId}", [
                'parent_id' => $grandchildId,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);

        // Parent CategoryType mismatch (Answer child under Question parent) is rejected with 422.
        $this->actingAs($admin)
            ->postJson('/api/v1/admin/categories', [
                'slug' => 'invalid-answer-child',
                'type' => CategoryType::Answer->value,
                'parent_id' => $rootId,
                'translations' => [
                    ['language_id' => $arabic->id, 'name' => 'تصنيف إجابة خاطئ'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);

        // Updating translation records sequential approved Version #2.
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/categories/{$grandchildId}", [
                'translations' => [
                    [
                        'language_id' => $arabic->id,
                        'name' => 'مبدأ السببية والضرورة',
                        'description' => 'تحديث محرر',
                    ],
                ],
            ])
            ->assertOk();

        $grandchildArTranslation = CategoryTranslation::query()
            ->where('category_id', $grandchildId)
            ->where('language_id', $arabic->id)
            ->firstOrFail();

        expect(
            Version::query()
                ->where('versionable_type', 'category_translation')
                ->where('versionable_id', $grandchildArTranslation->id)
                ->count(),
        )->toBe(2);

        // Deleting a category that still has children returns 409 Conflict; deleting leaf succeeds with 204.
        $this->actingAs($admin)
            ->deleteJson("/api/v1/admin/categories/{$childId}")
            ->assertConflict();

        $this->actingAs($admin)
            ->deleteJson("/api/v1/admin/categories/{$grandchildId}")
            ->assertNoContent();

        expect(Category::query()->whereKey($grandchildId)->exists())->toBeFalse();
    });

    it('manages multilingual tags with translation Version #1 lineage and surfaces tagged questions across languages', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();

        $translator = User::factory()->translator()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($translator)
            ->postJson('/api/v1/admin/tags', [
                'slug' => 'prophethood',
                'translations' => [
                    ['language_id' => $arabic->id, 'name' => 'النبوة'],
                ],
            ])
            ->assertForbidden();

        $tagResponse = $this->actingAs($admin)
            ->postJson('/api/v1/admin/tags', [
                'slug' => 'prophethood',
                'translations' => [
                    ['language_id' => $arabic->id, 'name' => 'النبوة'],
                    ['language_id' => $english->id, 'name' => 'Prophethood'],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'prophethood');

        $tagId = (int) $tagResponse->json('data.id');
        $tag = Tag::query()->findOrFail($tagId);
        $tagTranslations = TagTranslation::query()->where('tag_id', $tagId)->get();

        expect($tagTranslations)->toHaveCount(2);

        foreach ($tagTranslations as $tagTranslation) {
            expect(
                Version::query()
                    ->where('versionable_type', 'tag_translation')
                    ->where('versionable_id', $tagTranslation->id)
                    ->where('version_number', 1)
                    ->where('status', VersionStatus::Approved->value)
                    ->exists(),
            )->toBeTrue();
        }

        // Duplicate slug rejected with 422.
        $this->actingAs($admin)
            ->postJson('/api/v1/admin/tags', [
                'slug' => 'prophethood',
                'translations' => [
                    ['language_id' => $arabic->id, 'name' => 'تكرار'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);

        // Attach tag to a bilingual published question and verify public discovery in both ar and en.
        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'دلائل النبوة',
            'body' => 'تفصيل دلائل النبوة العقلية والتاريخية.',
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $english->id,
            'title' => 'Proofs of Prophethood',
            'body' => 'Detailed rational and historical proofs of prophethood.',
        ]);
        $question->tags()->attach($tag->id);

        $this->getJson('/api/v1/questions?lang=ar&tag_slug=prophethood')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $question->id);

        $this->getJson('/api/v1/questions?lang=en&tag_slug=prophethood')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $question->id);

        // Update tag translation & delete tag cleanly.
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/tags/{$tagId}", [
                'translations' => [
                    ['language_id' => $english->id, 'name' => 'Prophecy & Revelation'],
                ],
            ])
            ->assertOk();

        $this->actingAs($admin)
            ->deleteJson("/api/v1/admin/tags/{$tagId}")
            ->assertNoContent();

        expect(Tag::query()->whereKey($tagId)->exists())->toBeFalse();
    });

    it('creates canonical (min_id, max_id) bidirectional related-question links, rejects self-links and duplicates, and renders Inertia taxonomy management', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        $admin = User::factory()->admin()->create();

        $firstQuestion = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $firstQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'السؤال الأول في المعرفة',
            'body' => 'تفصيل السؤال الأول في المعرفة.',
        ]);

        $secondQuestion = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $secondQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'السؤال الثاني المرتبط',
            'body' => 'تفصيل السؤال الثاني المرتبط.',
        ]);

        [$lowerId, $higherId] = [
            min($firstQuestion->id, $secondQuestion->id),
            max($firstQuestion->id, $secondQuestion->id),
        ];

        $this->actingAs($contributor)
            ->postJson("/api/v1/admin/questions/{$higherId}/related/{$lowerId}")
            ->assertForbidden();

        // Self-link rejected with 422.
        $this->actingAs($admin)
            ->postJson("/api/v1/admin/questions/{$firstQuestion->id}/related/{$firstQuestion->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['related_question_id']);

        // Link in reverse order (higher -> lower) and assert canonical (lower, higher) storage.
        $this->actingAs($admin)
            ->postJson("/api/v1/admin/questions/{$higherId}/related/{$lowerId}")
            ->assertCreated()
            ->assertJsonPath('data.question_id', $lowerId)
            ->assertJsonPath('data.related_question_id', $higherId);

        expect(
            RelatedQuestion::query()
                ->where('question_id', $lowerId)
                ->where('related_question_id', $higherId)
                ->exists(),
        )->toBeTrue();

        // Duplicate link in either direction is rejected with 422.
        $this->actingAs($admin)
            ->postJson("/api/v1/admin/questions/{$lowerId}/related/{$higherId}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['related_question_id']);

        $this->actingAs($admin)
            ->postJson("/api/v1/admin/questions/{$higherId}/related/{$lowerId}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['related_question_id']);

        // Both public question detail endpoints surface the bidirectional related link.
        $this->getJson("/api/v1/questions/{$lowerId}?lang=ar")
            ->assertOk()
            ->assertJsonPath('data.related_questions.0.id', $higherId);

        $this->getJson("/api/v1/questions/{$higherId}?lang=ar")
            ->assertOk()
            ->assertJsonPath('data.related_questions.0.id', $lowerId);

        // Inertia admin taxonomy page renders for authorized admin and denies regular user.
        $this->actingAs($contributor)->get('/admin/taxonomy')->assertForbidden();
        $this->actingAs($admin)
            ->get('/admin/taxonomy')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/taxonomy/index')
                ->has('languages')
                ->has('categories')
                ->has('tags')
                ->has('relatedQuestions'),
            );

        // Unlinking from either order removes the canonical pair cleanly (204).
        $this->actingAs($admin)
            ->deleteJson("/api/v1/admin/questions/{$higherId}/related/{$lowerId}")
            ->assertNoContent();

        expect(RelatedQuestion::query()->count())->toBe(0);
    });
});
