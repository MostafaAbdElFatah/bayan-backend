<?php

declare(strict_types=1);

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Categories\Models\Category;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\Tag;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Requests\StoreVersionProposalRequest;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

/**
 * Build a StoreVersionProposalRequest bound to an optional authenticated user and payload.
 *
 * @param  array<string, mixed>  $payload
 */
function makeStoreVersionProposalRequest(?User $user, array $payload = []): StoreVersionProposalRequest
{
    $request = StoreVersionProposalRequest::create('/api/v1/versions', 'POST', $payload);
    $request->setContainer(app())->setRedirector(app('redirect'));
    $request->setUserResolver(static fn (): ?User => $user);

    return $request;
}

describe('StoreVersionProposalRequest authorization', function (): void {
    it('authorizes active contributors and translators according to target type and proposal mode while rejecting guests and unprivileged users', function (): void {
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $translationsOnlyUser = User::factory()->create();
        $translationsOnlyUser->givePermissionTo(PermissionName::TranslationsSubmit->value);

        $proposeOnlyUser = User::factory()->create();
        $proposeOnlyUser->givePermissionTo(PermissionName::VersionsPropose->value);

        $unprivilegedUser = User::factory()->create();
        $inactiveContributor = User::factory()->inactive()->create();
        $inactiveContributor->assignRole(RoleName::User->value);

        $questionEditPayload = ['versionable_type' => 'question', 'versionable_id' => 1];
        $newTranslationPayload = ['versionable_type' => 'question_translation', 'parent_id' => 1];
        $unknownTypePayload = ['versionable_type' => 'unknown_entity', 'versionable_id' => 1];

        expect(makeStoreVersionProposalRequest(null, $questionEditPayload)->authorize()->allowed())->toBeFalse()
            ->and(makeStoreVersionProposalRequest($unprivilegedUser, $questionEditPayload)->authorize()->allowed())->toBeFalse()
            ->and(makeStoreVersionProposalRequest($inactiveContributor, $questionEditPayload)->authorize()->allowed())->toBeFalse()
            ->and(makeStoreVersionProposalRequest($contributor, $questionEditPayload)->authorize()->allowed())->toBeTrue()
            ->and(makeStoreVersionProposalRequest($contributor, $newTranslationPayload)->authorize()->allowed())->toBeTrue()
            ->and(makeStoreVersionProposalRequest($contributor, $unknownTypePayload)->authorize()->allowed())->toBeTrue()
            ->and(makeStoreVersionProposalRequest($translationsOnlyUser, $questionEditPayload)->authorize()->allowed())->toBeFalse()
            ->and(makeStoreVersionProposalRequest($translationsOnlyUser, $newTranslationPayload)->authorize()->allowed())->toBeTrue()
            ->and(makeStoreVersionProposalRequest($proposeOnlyUser, $questionEditPayload)->authorize()->allowed())->toBeTrue()
            ->and(makeStoreVersionProposalRequest($proposeOnlyUser, $newTranslationPayload)->authorize()->allowed())->toBeFalse();
    });
});

describe('StoreVersionProposalRequest existing-target edit validation and normalization', function (): void {
    it('validates existing non-deleted targets, matching approved base_version_id, and typed snapshot payloads', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $questionCategory = Category::factory()->forQuestions()->create();
        $tag = Tag::factory()->create();
        $question = Question::factory()->approved()->create();
        $baseVersion = Version::factory()->forVersionable($question)->approved()->create([
            'version_number' => 1,
            'snapshot' => ['category_ids' => [], 'tag_ids' => []],
        ]);

        $request = makeStoreVersionProposalRequest($contributor, [
            'versionable_type' => 'question',
            'versionable_id' => $question->id,
            'base_version_id' => $baseVersion->id,
            'snapshot' => [
                'category_ids' => [(string) $questionCategory->id],
                'tag_ids' => [(string) $tag->id],
            ],
            'status' => null,
            'roles' => [],
        ]);

        $request->validateResolved();

        expect($request->isNewTranslationProposal())->toBeFalse()
            ->and($request->versionableType())->toBe('question')
            ->and($request->versionableId())->toBe($question->id)
            ->and($request->parentId())->toBeNull()
            ->and($request->baseVersionId())->toBe($baseVersion->id)
            ->and($request->resolvedTarget()?->is($question))->toBeTrue()
            ->and($request->resolvedBaseVersion()?->is($baseVersion))->toBeTrue()
            ->and($request->snapshotSchema()->toArray())->toBe([
                'category_ids' => [$questionCategory->id],
                'tag_ids' => [$tag->id],
            ]);

        $translation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);
        $translationBase = Version::factory()->forVersionable($translation)->approved()->create([
            'version_number' => 1,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => $translation->title,
                'body' => $translation->body,
            ],
        ]);

        $standaloneValidator = Validator::make([
            'versionable_type' => 'question_translation',
            'versionable_id' => $translation->id,
            'base_version_id' => $translationBase->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'Refined Scholarly Question Title',
                'body' => 'Refined question body validated via standalone rules.',
            ],
        ], (new StoreVersionProposalRequest)->rules());

        expect($standaloneValidator->passes())->toBeTrue();
    });

    it('rejects unknown morph types, soft-deleted targets or ancestors, mismatched or unapproved base versions, language-switching on existing translations, malformed snapshots, and prohibited attributes', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();
        $inactiveLanguage = Language::factory()->inactive()->create(['code' => 'zz']);
        $otherUser = User::factory()->create();

        $question = Question::factory()->approved()->create();
        $translation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);
        $pendingBase = Version::factory()->forVersionable($translation)->pending()->create([
            'version_number' => 1,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => $translation->title,
                'body' => $translation->body,
            ],
        ]);

        $otherQuestion = Question::factory()->approved()->create();
        $otherBaseVersion = Version::factory()->forVersionable($otherQuestion)->approved()->create([
            'version_number' => 1,
            'snapshot' => ['category_ids' => [], 'tag_ids' => []],
        ]);

        $deletedQuestion = Question::factory()->approved()->create();
        $translationUnderDeletedQuestion = QuestionTranslation::factory()->approved()->create([
            'question_id' => $deletedQuestion->id,
            'language_id' => $arabic->id,
        ]);
        $deletedQuestionBase = Version::factory()->forVersionable($deletedQuestion)->approved()->create([
            'version_number' => 1,
            'snapshot' => ['category_ids' => [], 'tag_ids' => []],
        ]);
        $deletedTranslationBase = Version::factory()->forVersionable($translationUnderDeletedQuestion)->approved()->create([
            'version_number' => 1,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'Title',
                'body' => 'Body',
            ],
        ]);
        $deletedQuestion->delete();

        $step = ResponseMethodologyStep::factory()->create([
            'methodology_type' => MethodologyType::Descriptive,
            'step_order' => 1,
        ]);
        $stepBase = Version::factory()->forVersionable($step)->approved()->create([
            'version_number' => 1,
            'snapshot' => ['methodology_type' => 1, 'step_order' => 1],
        ]);

        $unknownValidator = Validator::make([
            'versionable_type' => 'unknown_entity',
            'versionable_id' => 1,
            'snapshot' => ['foo' => 'bar'],
        ], (new StoreVersionProposalRequest)->rules());
        expect($unknownValidator->fails())->toBeTrue()
            ->and($unknownValidator->errors()->keys())->toContain('versionable_type');

        $deletedValidator = Validator::make([
            'versionable_type' => 'question',
            'versionable_id' => $deletedQuestion->id,
            'base_version_id' => $deletedQuestionBase->id,
            'snapshot' => ['category_ids' => [], 'tag_ids' => []],
        ], (new StoreVersionProposalRequest)->rules());
        expect($deletedValidator->fails())->toBeTrue()
            ->and($deletedValidator->errors()->keys())->toContain('versionable_id');

        $deletedAncestorValidator = Validator::make([
            'versionable_type' => 'question_translation',
            'versionable_id' => $translationUnderDeletedQuestion->id,
            'base_version_id' => $deletedTranslationBase->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'Title',
                'body' => 'Body',
            ],
        ], (new StoreVersionProposalRequest)->rules());
        expect($deletedAncestorValidator->fails())->toBeTrue()
            ->and($deletedAncestorValidator->errors()->keys())->toContain('versionable_id');

        $pendingBaseValidator = Validator::make([
            'versionable_type' => 'question_translation',
            'versionable_id' => $translation->id,
            'base_version_id' => $pendingBase->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'Title',
                'body' => 'Body',
            ],
        ], (new StoreVersionProposalRequest)->rules());
        expect($pendingBaseValidator->fails())->toBeTrue()
            ->and($pendingBaseValidator->errors()->keys())->toContain('base_version_id');

        $languageSwitchValidator = Validator::make([
            'versionable_type' => 'question_translation',
            'versionable_id' => $translation->id,
            'base_version_id' => $otherBaseVersion->id,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => 'Switched Language',
                'body' => 'Attempting to switch language_id on existing translation row.',
            ],
        ], (new StoreVersionProposalRequest)->rules());
        expect($languageSwitchValidator->fails())->toBeTrue()
            ->and($languageSwitchValidator->errors()->keys())->toContain('base_version_id', 'snapshot.language_id');

        $malformedStepValidator = Validator::make([
            'versionable_type' => 'methodology_step',
            'versionable_id' => $step->id,
            'base_version_id' => $stepBase->id,
            'snapshot' => [
                'methodology_type' => 99,
                'step_order' => 0,
            ],
        ], (new StoreVersionProposalRequest)->rules());
        expect($malformedStepValidator->fails())->toBeTrue()
            ->and($malformedStepValidator->errors()->keys())->toContain(
                'snapshot.methodology_type',
                'snapshot.step_order',
            );

        $privilegeInjectionValidator = Validator::make([
            'versionable_type' => 'question_translation',
            'versionable_id' => $translation->id,
            'base_version_id' => $otherBaseVersion->id,
            'snapshot' => [
                'language_id' => $inactiveLanguage->id,
                'title' => '',
            ],
            'user_id' => $otherUser->id,
            'submitted_by' => $otherUser->id,
            'version_number' => 9,
            'status' => VersionStatus::Approved->wireValue(),
            'reviewed_by' => $otherUser->id,
            'reviewed_at' => now()->toIso8601String(),
            'translated_by' => $otherUser->id,
            'role' => RoleName::Admin->value,
            'roles' => [RoleName::Admin->value],
            'permissions' => [PermissionName::VersionsReviewContent->value],
        ], (new StoreVersionProposalRequest)->rules());

        expect($privilegeInjectionValidator->fails())->toBeTrue()
            ->and($privilegeInjectionValidator->errors()->keys())->toContain(
                'base_version_id',
                'snapshot.language_id',
                'snapshot.title',
                'snapshot.body',
                'user_id',
                'submitted_by',
                'version_number',
                'status',
                'reviewed_by',
                'reviewed_at',
                'translated_by',
                'role',
                'roles',
                'permissions',
            );
    });
});

describe('StoreVersionProposalRequest new-language translation proposal mode', function (): void {
    it('accepts brand-new translation proposals via parent_id and rejects duplicate languages, non-null base_version_id, non-translation parent_id, or soft-deleted parents', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();
        $translator = User::factory()->translator()->create();

        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);

        $newTranslationRequest = makeStoreVersionProposalRequest($translator, [
            'versionable_type' => 'question_translation',
            'parent_id' => $question->id,
            'base_version_id' => null,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => '  Proposed English Question Translation  ',
                'body' => '  Full proposed English translation awaiting editorial approval.  ',
            ],
        ]);

        $newTranslationRequest->validateResolved();

        expect($newTranslationRequest->isNewTranslationProposal())->toBeTrue()
            ->and($newTranslationRequest->versionableId())->toBeNull()
            ->and($newTranslationRequest->parentId())->toBe($question->id)
            ->and($newTranslationRequest->baseVersionId())->toBeNull()
            ->and($newTranslationRequest->resolvedParentTarget()?->is($question))->toBeTrue()
            ->and($newTranslationRequest->snapshotSchema()->toArray())->toBe([
                'language_id' => $english->id,
                'title' => 'Proposed English Question Translation',
                'body' => 'Full proposed English translation awaiting editorial approval.',
            ]);

        $duplicateValidator = Validator::make([
            'versionable_type' => 'question_translation',
            'parent_id' => $question->id,
            'base_version_id' => null,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'Duplicate Arabic Translation',
                'body' => 'Attempting duplicate language translation.',
            ],
        ], (new StoreVersionProposalRequest)->rules());
        expect($duplicateValidator->fails())->toBeTrue()
            ->and($duplicateValidator->errors()->keys())->toContain('snapshot.language_id');

        $nonNullBaseValidator = Validator::make([
            'versionable_type' => 'question_translation',
            'parent_id' => $question->id,
            'base_version_id' => 1,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => 'English Translation',
                'body' => 'English body with prohibited base_version_id.',
            ],
        ], (new StoreVersionProposalRequest)->rules());
        expect($nonNullBaseValidator->fails())->toBeTrue()
            ->and($nonNullBaseValidator->errors()->keys())->toContain('base_version_id');

        $nonTranslationParentValidator = Validator::make([
            'versionable_type' => 'question',
            'parent_id' => $question->id,
            'snapshot' => ['category_ids' => [], 'tag_ids' => []],
        ], (new StoreVersionProposalRequest)->rules());
        expect($nonTranslationParentValidator->fails())->toBeTrue()
            ->and($nonTranslationParentValidator->errors()->keys())->toContain('versionable_id', 'parent_id');

        $deletedQuestion = Question::factory()->approved()->create();
        $deletedQuestion->delete();

        $deletedParentValidator = Validator::make([
            'versionable_type' => 'question_translation',
            'parent_id' => $deletedQuestion->id,
            'base_version_id' => null,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => 'Translation on Deleted Question',
                'body' => 'Should be rejected because parent question is soft-deleted.',
            ],
        ], (new StoreVersionProposalRequest)->rules());
        expect($deletedParentValidator->fails())->toBeTrue()
            ->and($deletedParentValidator->errors()->keys())->toContain('parent_id');

        $missingTargetAndParentValidator = Validator::make([
            'versionable_type' => 'question_translation',
            'snapshot' => [
                'language_id' => $english->id,
                'title' => 'Missing Both IDs',
                'body' => 'Neither versionable_id nor parent_id was supplied.',
            ],
        ], (new StoreVersionProposalRequest)->rules());
        expect($missingTargetAndParentValidator->fails())->toBeTrue()
            ->and($missingTargetAndParentValidator->errors()->keys())->toContain('versionable_id');

        $bothTargetAndParentValidator = Validator::make([
            'versionable_type' => 'question_translation',
            'versionable_id' => 1,
            'parent_id' => $question->id,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => 'Ambiguous Target and Parent',
                'body' => 'Both versionable_id and parent_id were supplied simultaneously.',
            ],
        ], (new StoreVersionProposalRequest)->rules());
        expect($bothTargetAndParentValidator->fails())->toBeTrue()
            ->and($bothTargetAndParentValidator->errors()->keys())->toContain('parent_id', 'base_version_id');
    });
});
