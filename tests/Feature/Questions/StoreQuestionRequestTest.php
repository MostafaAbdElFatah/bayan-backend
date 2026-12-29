<?php

declare(strict_types=1);

use App\Features\Categories\Models\Category;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Requests\StoreQuestionRequest;
use App\Features\Tags\Models\Tag;
use App\Features\Users\Models\User;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('StoreQuestionRequest authorization', function (): void {
    it('allows active users holding questions.submit or questions.publish and denies guests, inactive users, and unprivileged users', function (): void {
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $publisherOnly = User::factory()->create();
        $publisherOnly->givePermissionTo(PermissionName::QuestionsPublish->value);

        $inactiveContributor = User::factory()->inactive()->create();
        $inactiveContributor->assignRole(RoleName::User->value);

        $unprivilegedUser = User::factory()->create();

        $makeRequest = static function (?User $user): StoreQuestionRequest {
            $request = StoreQuestionRequest::create('/api/v1/questions', 'POST');
            $request->setUserResolver(static fn (): ?User => $user);

            return $request;
        };

        expect($makeRequest(null)->authorize()->allowed())->toBeFalse();
        expect($makeRequest($unprivilegedUser)->authorize()->allowed())->toBeFalse();
        expect($makeRequest($inactiveContributor)->authorize()->allowed())->toBeFalse();
        expect($makeRequest($contributor)->authorize()->allowed())->toBeTrue();
        expect($makeRequest($publisherOnly)->authorize()->allowed())->toBeTrue();
    });
});

describe('StoreQuestionRequest validation and privilege-attribute stripping', function (): void {
    it('accepts contributor title-and-body payloads without language_id, category_ids, or tag_ids as well as null language_id for auto-detection', function (): void {
        $minimalValidator = Validator::make([
            'title' => 'ما معيار التواتر في نقل الأخبار التاريخية؟',
            'body' => 'نرجو بيان الشروط المعرفية للتواتر وكيفية تمييزه عن أخبار الآحاد في المصادر المعتمدة.',
        ], (new StoreQuestionRequest)->rules());

        expect($minimalValidator->passes())->toBeTrue();
        expect($minimalValidator->validated())->toBe([
            'title' => 'ما معيار التواتر في نقل الأخبار التاريخية؟',
            'body' => 'نرجو بيان الشروط المعرفية للتواتر وكيفية تمييزه عن أخبار الآحاد في المصادر المعتمدة.',
        ]);

        $autoDetectValidator = Validator::make([
            'language_id' => null,
            'title' => 'What is the epistemic criterion for corroboration?',
            'body' => 'Please clarify how independent transmission chains establish epistemic certainty.',
        ], (new StoreQuestionRequest)->rules());

        expect($autoDetectValidator->passes())->toBeTrue();
        expect($autoDetectValidator->validated())->toBe([
            'language_id' => null,
            'title' => 'What is the epistemic criterion for corroboration?',
            'body' => 'Please clarify how independent transmission chains establish epistemic certainty.',
        ]);
    });

    it('accepts valid editorial question payloads and strips null prohibited attributes from validated data', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $questionCategory = Category::factory()->forQuestions()->create();
        $tag = Tag::factory()->create();

        $payload = [
            'language_id' => $arabic->id,
            'title' => 'ما معيار التواتر في نقل الأخبار التاريخية؟',
            'body' => 'نرجو بيان الشروط المعرفية للتواتر وكيفية تمييزه عن أخبار الآحاد في المصادر المعتمدة.',
            'category_ids' => [$questionCategory->id],
            'tag_ids' => [$tag->id],
            'publish_immediately' => true,
            'user_id' => null,
            'status' => null,
            'roles' => [],
        ];

        $validator = Validator::make($payload, (new StoreQuestionRequest)->rules());

        expect($validator->passes())->toBeTrue();
        expect($validator->validated())->toBe([
            'language_id' => $arabic->id,
            'title' => 'ما معيار التواتر في نقل الأخبار التاريخية؟',
            'body' => 'نرجو بيان الشروط المعرفية للتواتر وكيفية تمييزه عن أخبار الآحاد في المصادر المعتمدة.',
            'publish_immediately' => true,
            'category_ids' => [$questionCategory->id],
            'tag_ids' => [$tag->id],
        ]);
    });

    it('rejects inactive languages, invalid field bounds, answer-typed or duplicate categories, and unknown or duplicate tags', function (): void {
        $inactiveLanguage = Language::factory()->inactive()->create(['code' => 'zz']);
        $questionCategory = Category::factory()->forQuestions()->create();
        $answerCategory = Category::factory()->forAnswers()->create();
        $tag = Tag::factory()->create();

        $validator = Validator::make([
            'language_id' => $inactiveLanguage->id,
            'title' => str_repeat('a', 256),
            'body' => 'Too short',
            'category_ids' => [$questionCategory->id, $questionCategory->id, $answerCategory->id],
            'tag_ids' => [$tag->id, $tag->id, $tag->id + 999],
            'publish_immediately' => 'not-a-boolean',
        ], (new StoreQuestionRequest)->rules());

        expect($validator->fails())->toBeTrue();
        expect($validator->errors()->keys())->toEqualCanonicalizing([
            'language_id',
            'title',
            'body',
            'category_ids.0',
            'category_ids.1',
            'category_ids.2',
            'tag_ids.0',
            'tag_ids.1',
            'tag_ids.2',
            'publish_immediately',
        ]);
    });

    it('prohibits client-injected ownership, role, permission, and review attributes', function (): void {
        $activeLanguage = Language::factory()->arabic()->create();
        $otherUser = User::factory()->create();

        $validator = Validator::make([
            'language_id' => $activeLanguage->id,
            'title' => 'Valid inquiry title attempting privilege escalation',
            'body' => 'A sufficiently detailed question body attempting to inject ownership and moderation fields.',
            'user_id' => $otherUser->id,
            'status' => ContentStatus::Approved->value,
            'role' => RoleName::Admin->value,
            'roles' => [RoleName::Admin->value],
            'permissions' => [PermissionName::QuestionsPublish->value],
            'reviewed_by' => $otherUser->id,
            'reviewed_at' => now()->toIso8601String(),
            'translated_by' => $otherUser->id,
        ], (new StoreQuestionRequest)->rules());

        expect($validator->fails())->toBeTrue();
        expect($validator->errors()->keys())->toEqualCanonicalizing([
            'user_id',
            'status',
            'role',
            'roles',
            'permissions',
            'reviewed_by',
            'reviewed_at',
            'translated_by',
        ]);
    });
});
