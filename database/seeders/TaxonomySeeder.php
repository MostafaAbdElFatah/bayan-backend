<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Languages\Models\Language;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Shared\Enums\ContentStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TaxonomySeeder extends Seeder
{
    /**
     * Seed baseline hierarchical categories and cross-cutting tags with Arabic and English translations.
     */
    public function run(): void
    {
        $arabic = Language::query()->where('code', 'ar')->first();
        $english = Language::query()->where('code', 'en')->first();

        if ($arabic === null || $english === null) {
            $this->call(LanguageSeeder::class);
            $arabic = Language::query()->where('code', 'ar')->firstOrFail();
            $english = Language::query()->where('code', 'en')->firstOrFail();
        }

        $editor = $this->resolveEditor();

        $this->seedCategories($arabic, $english, $editor);
        $this->seedTags($arabic, $english, $editor);
    }

    private function resolveEditor(): User
    {
        $existing = User::query()->where('is_active', true)->orderBy('id')->first();

        if ($existing !== null) {
            return $existing;
        }

        return User::query()->firstOrCreate(
            ['email' => 'system@bayan.local'],
            [
                'name' => 'BAYAN Editorial System',
                'email_verified_at' => now(),
                'password' => Hash::make(Str::random(40)),
                'is_active' => true,
            ],
        );
    }

    private function seedCategories(Language $arabic, Language $english, User $editor): void
    {
        /** @var list<array{slug: string, parent: string|null, type: CategoryType, translations: array<string, array{name: string, description: string}>}> $definitions */
        $definitions = [
            [
                'slug' => 'creed-and-faith',
                'parent' => null,
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'العقيدة والإيمان', 'description' => 'الأسئلة المتعلقة بأصول الإيمان والتوحيد.'],
                    'en' => ['name' => 'Creed & Faith', 'description' => 'Questions concerning foundational beliefs and monotheism.'],
                ],
            ],
            [
                'slug' => 'existence-of-god',
                'parent' => 'creed-and-faith',
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'وجود الله', 'description' => 'شبهات وأدلة وجود الخالق وصفاته.'],
                    'en' => ['name' => 'Existence of God', 'description' => 'Doubts and arguments regarding the existence and attributes of God.'],
                ],
            ],
            [
                'slug' => 'philosophy-and-epistemology',
                'parent' => null,
                'type' => CategoryType::Question,
                'translations' => [
                    'ar' => ['name' => 'الفلسفة والمعرفة', 'description' => 'قضايا المنطق ونظرية المعرفة والعلم.'],
                    'en' => ['name' => 'Philosophy & Epistemology', 'description' => 'Topics on logic, epistemology, and scientific reasoning.'],
                ],
            ],
            [
                'slug' => 'rational-arguments',
                'parent' => null,
                'type' => CategoryType::Answer,
                'translations' => [
                    'ar' => ['name' => 'الأدلة العقلية', 'description' => 'إجابات مبنية على الاستدلال العقلي والمنطقي.'],
                    'en' => ['name' => 'Rational Arguments', 'description' => 'Responses grounded in rational and logical inference.'],
                ],
            ],
            [
                'slug' => 'textual-evidence',
                'parent' => null,
                'type' => CategoryType::Answer,
                'translations' => [
                    'ar' => ['name' => 'الأدلة النصية', 'description' => 'إجابات موثقة بالنصوص والمصادر المعتمدة.'],
                    'en' => ['name' => 'Textual Evidence', 'description' => 'Responses documented with primary textual sources.'],
                ],
            ],
        ];

        $languages = ['ar' => $arabic, 'en' => $english];
        /** @var array<string, int> $slugIds */
        $slugIds = [];

        foreach ($definitions as $definition) {
            $category = Category::query()->updateOrCreate(
                ['slug' => $definition['slug']],
                [
                    'parent_id' => $definition['parent'] !== null ? ($slugIds[$definition['parent']] ?? null) : null,
                    'type' => $definition['type'],
                ],
            );

            $slugIds[$definition['slug']] = $category->id;

            foreach ($definition['translations'] as $code => $translation) {
                CategoryTranslation::query()->updateOrCreate(
                    [
                        'category_id' => $category->id,
                        'language_id' => $languages[$code]->id,
                    ],
                    [
                        'name' => $translation['name'],
                        'description' => $translation['description'],
                        'status' => ContentStatus::Approved,
                        'translated_by' => $editor->id,
                        'reviewed_by' => $editor->id,
                        'reviewed_at' => now(),
                    ],
                );
            }
        }
    }

    private function seedTags(Language $arabic, Language $english, User $editor): void
    {
        /** @var list<array{slug: string, translations: array<string, string>}> $definitions */
        $definitions = [
            ['slug' => 'causality', 'translations' => ['ar' => 'السببية', 'en' => 'Causality']],
            ['slug' => 'epistemology', 'translations' => ['ar' => 'نظرية المعرفة', 'en' => 'Epistemology']],
            ['slug' => 'history', 'translations' => ['ar' => 'التاريخ', 'en' => 'History']],
            ['slug' => 'ethics', 'translations' => ['ar' => 'الأخلاق', 'en' => 'Ethics']],
            ['slug' => 'science', 'translations' => ['ar' => 'العلم', 'en' => 'Science']],
        ];

        $languages = ['ar' => $arabic, 'en' => $english];

        foreach ($definitions as $definition) {
            $tag = Tag::query()->updateOrCreate(['slug' => $definition['slug']]);

            foreach ($definition['translations'] as $code => $name) {
                TagTranslation::query()->updateOrCreate(
                    [
                        'tag_id' => $tag->id,
                        'language_id' => $languages[$code]->id,
                    ],
                    [
                        'name' => $name,
                        'status' => ContentStatus::Approved,
                        'translated_by' => $editor->id,
                        'reviewed_by' => $editor->id,
                        'reviewed_at' => now(),
                    ],
                );
            }
        }
    }
}
