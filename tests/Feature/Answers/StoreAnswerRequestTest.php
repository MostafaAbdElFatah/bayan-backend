<?php

declare(strict_types=1);

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Requests\StoreAnswerRequest;
use App\Features\Categories\Models\Category;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

/**
 * Build a StoreAnswerRequest bound to an optional authenticated user, target question, and payload.
 *
 * @param  array<string, mixed>  $payload
 */
function makeStoreAnswerRequest(?User $user, ?Question $question = null, array $payload = []): StoreAnswerRequest
{
    $request = StoreAnswerRequest::create('/api/v1/questions/1/answers', 'POST', $payload);
    $request->setUserResolver(static fn (): ?User => $user);

    if ($question !== null) {
        $route = new Route('POST', '/api/v1/questions/{question}/answers', static fn (): null => null);
        $route->bind($request);
        $route->setParameter('question', $question);
        $request->setRouteResolver(static fn (): Route => $route);
    }

    return $request;
}

describe('StoreAnswerRequest authorization and direct publish flag', function (): void {
    it('authorizes active answers.submit and answers.publish actors and enforces 404/403 boundaries on target questions', function (): void {
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $publisherOnly = User::factory()->create();
        $publisherOnly->givePermissionTo(PermissionName::AnswersPublish->value);

        $superAdmin = User::factory()->superAdmin()->create();
        $reviewer = User::factory()->reviewer()->create();
        $unprivilegedUser = User::factory()->create();

        $inactiveContributor = User::factory()->inactive()->create();
        $inactiveContributor->assignRole(RoleName::User->value);

        $inactivePublisher = User::factory()->inactive()->create();
        $inactivePublisher->givePermissionTo(PermissionName::AnswersPublish->value);

        $inactiveSuperAdmin = User::factory()->superAdmin()->inactive()->create();

        $approvedQuestion = Question::factory()->approved()->create();
        $thirdPartyPendingQuestion = Question::factory()->pending()->create();
        $ownPendingQuestion = Question::factory()->pending()->create(['user_id' => $contributor->id]);
        $deletedQuestion = Question::factory()->approved()->create();
        $deletedQuestion->delete();

        expect(makeStoreAnswerRequest(null, $approvedQuestion)->authorize()->allowed())->toBeFalse();
        expect(makeStoreAnswerRequest($unprivilegedUser, $approvedQuestion)->authorize()->allowed())->toBeFalse();
        expect(makeStoreAnswerRequest($inactiveContributor, $approvedQuestion)->authorize()->allowed())->toBeFalse();
        expect(makeStoreAnswerRequest($inactivePublisher, $approvedQuestion)->authorize()->allowed())->toBeFalse();
        expect(makeStoreAnswerRequest($inactiveSuperAdmin, $approvedQuestion)->authorize()->allowed())->toBeFalse();

        expect(makeStoreAnswerRequest($contributor)->authorize()->allowed())->toBeTrue();
        expect(makeStoreAnswerRequest($contributor, $approvedQuestion)->authorize()->allowed())->toBeTrue();
        expect(makeStoreAnswerRequest($publisherOnly, $approvedQuestion)->authorize()->allowed())->toBeTrue();
        expect(makeStoreAnswerRequest($superAdmin, $approvedQuestion)->authorize()->allowed())->toBeTrue();

        $deletedForContributor = makeStoreAnswerRequest($contributor, $deletedQuestion)->authorize();
        expect($deletedForContributor->allowed())->toBeFalse();
        expect($deletedForContributor->status())->toBe(HttpResponse::HTTP_NOT_FOUND);

        $deletedForSuperAdmin = makeStoreAnswerRequest($superAdmin, $deletedQuestion)->authorize();
        expect($deletedForSuperAdmin->allowed())->toBeFalse();
        expect($deletedForSuperAdmin->status())->toBe(HttpResponse::HTTP_NOT_FOUND);

        $thirdPartyPendingResponse = makeStoreAnswerRequest($contributor, $thirdPartyPendingQuestion)->authorize();
        expect($thirdPartyPendingResponse->allowed())->toBeFalse();
        expect($thirdPartyPendingResponse->status())->toBe(HttpResponse::HTTP_NOT_FOUND);

        $ownPendingResponse = makeStoreAnswerRequest($contributor, $ownPendingQuestion)->authorize();
        expect($ownPendingResponse->allowed())->toBeFalse();
        expect($ownPendingResponse->status())->not->toBe(HttpResponse::HTTP_NOT_FOUND);

        $reviewerPendingResponse = makeStoreAnswerRequest($reviewer, $thirdPartyPendingQuestion)->authorize();
        expect($reviewerPendingResponse->allowed())->toBeFalse();
        expect($reviewerPendingResponse->status())->not->toBe(HttpResponse::HTTP_NOT_FOUND);
    });

    it('enables shouldPublishImmediately only for active actors holding answers.publish when publish_immediately is true', function (): void {
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $inactiveAdmin = User::factory()->admin()->inactive()->create();

        expect(makeStoreAnswerRequest(null, null, ['publish_immediately' => true])->shouldPublishImmediately())->toBeFalse();
        expect(makeStoreAnswerRequest($contributor, null, ['publish_immediately' => true])->shouldPublishImmediately())->toBeFalse();
        expect(makeStoreAnswerRequest($inactiveAdmin, null, ['publish_immediately' => true])->shouldPublishImmediately())->toBeFalse();
        expect(makeStoreAnswerRequest($admin, null, ['publish_immediately' => false])->shouldPublishImmediately())->toBeFalse();
        expect(makeStoreAnswerRequest($admin, null, ['publish_immediately' => true])->shouldPublishImmediately())->toBeTrue();
        expect(makeStoreAnswerRequest($superAdmin, null, ['publish_immediately' => true])->shouldPublishImmediately())->toBeTrue();
    });
});

describe('StoreAnswerRequest validation and privilege-attribute stripping', function (): void {
    it('accepts pending contributor payloads with omitted, empty, or null steps and strips null prohibited keys', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $basePayload = [
            'language_id' => $arabic->id,
            'short_answer' => 'خلاصة علمية موجزة ومستوفية.',
            'detailed_answer' => 'بيان علمي مفصل يوضح الأدلة المعتمدة والمراجع الأصلية.',
            'user_id' => null,
            'question_id' => null,
            'status' => null,
            'roles' => [],
        ];

        $omittedValidator = Validator::make($basePayload, (new StoreAnswerRequest)->rules());
        expect($omittedValidator->passes())->toBeTrue();
        expect($omittedValidator->validated())->toBe([
            'language_id' => $arabic->id,
            'short_answer' => 'خلاصة علمية موجزة ومستوفية.',
            'detailed_answer' => 'بيان علمي مفصل يوضح الأدلة المعتمدة والمراجع الأصلية.',
        ]);

        $emptyStepsValidator = Validator::make([...$basePayload, 'steps' => []], (new StoreAnswerRequest)->rules());
        expect($emptyStepsValidator->passes())->toBeTrue();

        $nullStepsValidator = Validator::make([...$basePayload, 'steps' => null], (new StoreAnswerRequest)->rules());
        expect($nullStepsValidator->passes())->toBeTrue();
    });

    it('accepts complete answer payloads with answer-typed categories and ordered methodology steps', function (): void {
        $english = Language::factory()->english()->create();
        $answerCategory = Category::factory()->forAnswers()->create();

        $payload = [
            'language_id' => $english->id,
            'short_answer' => 'Concise summary of the scholarly answer.',
            'detailed_answer' => 'Detailed cited explanation addressing the question thoroughly.',
            'category_ids' => [$answerCategory->id],
            'publish_immediately' => true,
            'steps' => [
                [
                    'step_order' => 1,
                    'methodology_type' => MethodologyType::Analytical->value,
                    'name' => 'Analyze primary textual evidence',
                    'description' => 'Examine core phrasing and context across authoritative sources.',
                ],
                [
                    'step_order' => 2,
                    'methodology_type' => MethodologyType::Comparative->value,
                    'name' => 'Compare parallel passages',
                    'description' => 'Synthesize findings alongside corroborating historical references.',
                ],
            ],
        ];

        $validator = Validator::make($payload, (new StoreAnswerRequest)->rules());

        expect($validator->passes())->toBeTrue();
        expect($validator->validated())->toBe([
            'language_id' => $english->id,
            'short_answer' => 'Concise summary of the scholarly answer.',
            'detailed_answer' => 'Detailed cited explanation addressing the question thoroughly.',
            'publish_immediately' => true,
            'category_ids' => [$answerCategory->id],
            'steps' => $payload['steps'],
        ]);
    });

    it('requires at least one methodology step when an authorized answers.publish actor sets publish_immediately to true', function (): void {
        $english = Language::factory()->english()->create();
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        $admin = User::factory()->admin()->create();

        $payloadWithoutSteps = [
            'language_id' => $english->id,
            'short_answer' => 'Concise summary without methodology steps.',
            'detailed_answer' => 'Detailed explanation attempting immediate publication without steps.',
            'publish_immediately' => true,
            'steps' => [],
        ];

        $contributorRules = makeStoreAnswerRequest($contributor, null, $payloadWithoutSteps)->rules();
        expect(Validator::make($payloadWithoutSteps, $contributorRules)->passes())->toBeTrue();

        $adminRules = makeStoreAnswerRequest($admin, null, $payloadWithoutSteps)->rules();
        $adminValidator = Validator::make($payloadWithoutSteps, $adminRules);
        expect($adminValidator->fails())->toBeTrue();
        expect($adminValidator->errors()->keys())->toContain('steps');

        $adminFalseFlagPayload = [...$payloadWithoutSteps, 'publish_immediately' => false];
        $adminFalseFlagRules = makeStoreAnswerRequest($admin, null, $adminFalseFlagPayload)->rules();
        expect(Validator::make($adminFalseFlagPayload, $adminFalseFlagRules)->passes())->toBeTrue();
    });

    it('rejects inactive languages, blank answers, invalid categories, invalid methodology steps, and prohibited privilege attributes', function (): void {
        $inactiveLanguage = Language::factory()->inactive()->create(['code' => 'zz']);
        $questionCategory = Category::factory()->forQuestions()->create();
        $answerCategory = Category::factory()->forAnswers()->create();
        $otherUser = User::factory()->create();

        $validator = Validator::make([
            'language_id' => $inactiveLanguage->id,
            'short_answer' => '   ',
            'detailed_answer' => "\t\n ",
            'category_ids' => [$answerCategory->id, $answerCategory->id, $questionCategory->id],
            'publish_immediately' => 'not-a-boolean',
            'steps' => [
                [
                    'step_order' => 1,
                    'methodology_type' => 99,
                    'name' => '   ',
                    'description' => '   ',
                ],
                [
                    'step_order' => 1,
                    'methodology_type' => MethodologyType::Descriptive->value,
                    'name' => str_repeat('n', 256),
                    'description' => 'Valid step description with duplicated step order.',
                ],
            ],
            'user_id' => $otherUser->id,
            'question_id' => 99,
            'status' => ContentStatus::Approved->value,
            'role' => RoleName::Admin->value,
            'roles' => [RoleName::Admin->value],
            'permissions' => [PermissionName::AnswersPublish->value],
            'reviewed_by' => $otherUser->id,
            'reviewed_at' => now()->toIso8601String(),
            'translated_by' => $otherUser->id,
        ], (new StoreAnswerRequest)->rules());

        expect($validator->fails())->toBeTrue();
        expect($validator->errors()->keys())->toContain(
            'language_id',
            'short_answer',
            'detailed_answer',
            'category_ids.0',
            'category_ids.1',
            'category_ids.2',
            'publish_immediately',
            'steps.0.methodology_type',
            'steps.0.name',
            'steps.0.description',
            'steps.1.step_order',
            'steps.1.name',
            'user_id',
            'question_id',
            'status',
            'role',
            'roles',
            'permissions',
            'reviewed_by',
            'reviewed_at',
            'translated_by',
        );
    });
});
