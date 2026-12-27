<?php

declare(strict_types=1);

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Exceptions\UnpublishableAnswerException;
use App\Features\Auth\Exceptions\LastSuperAdminProtectedException;
use App\Features\Auth\Exceptions\SystemRoleProtectedException;
use App\Features\Categories\Enums\CategoryType;
use App\Features\Languages\Exceptions\DefaultLanguageProtectedException;
use App\Features\Questions\Exceptions\QuestionHasAnswersDeletionException;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Exceptions\StaleBaseVersionConflictException;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\TextDirection;
use App\Shared\Enums\VersionStatus;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

uses(TestCase::class);

describe('domain enums', function (): void {
    it('defines the expected cases and backed values for each domain enum', function (
        string $enumClass,
        array $expectedMap,
    ): void {
        $actualMap = [];

        foreach ($enumClass::cases() as $case) {
            $actualMap[$case->name] = $case->value;
        }

        expect($actualMap)->toBe($expectedMap);
    })->with([
        'RoleName' => [
            RoleName::class,
            [
                'SuperAdmin' => 'super-admin',
                'Admin' => 'admin',
                'Reviewer' => 'reviewer',
                'Translator' => 'translator',
                'User' => 'user',
            ],
        ],
        'PermissionName' => [
            PermissionName::class,
            [
                'QuestionsSubmit' => 'questions.submit',
                'QuestionsPublish' => 'questions.publish',
                'QuestionsModerate' => 'questions.moderate',
                'CommentsCreate' => 'comments.create',
                'CommentsModerate' => 'comments.moderate',
                'AnswersSubmit' => 'answers.submit',
                'AnswersPublish' => 'answers.publish',
                'AnswersModerate' => 'answers.moderate',
                'VersionsPropose' => 'versions.propose',
                'VersionsReviewContent' => 'versions.review.content',
                'VersionsReviewTranslations' => 'versions.review.translations',
                'TranslationsSubmit' => 'translations.submit',
                'TranslationsReview' => 'translations.review',
                'LanguagesManage' => 'languages.manage',
                'CategoriesManage' => 'categories.manage',
                'TagsManage' => 'tags.manage',
                'RelatedQuestionsManage' => 'related-questions.manage',
                'UsersManage' => 'users.manage',
                'RolesManage' => 'roles.manage',
            ],
        ],
        'TextDirection' => [
            TextDirection::class,
            [
                'Rtl' => 'rtl',
                'Ltr' => 'ltr',
            ],
        ],
        'ContentStatus' => [
            ContentStatus::class,
            [
                'Pending' => 'pending',
                'Approved' => 'approved',
                'Rejected' => 'rejected',
            ],
        ],
        'VersionStatus' => [
            VersionStatus::class,
            [
                'Pending' => 'pending',
                'Approved' => 'approved',
                'Rejected' => 'rejected',
            ],
        ],
        'VersionCommentType' => [
            VersionCommentType::class,
            [
                'General' => 'general',
                'ChangeRequest' => 'change_request',
                'Rejection' => 'rejection',
            ],
        ],
        'CategoryType' => [
            CategoryType::class,
            [
                'Question' => 1,
                'Answer' => 2,
            ],
        ],
        'MethodologyType' => [
            MethodologyType::class,
            [
                'Descriptive' => 1,
                'Experimental' => 2,
                'Analytical' => 3,
                'Comparative' => 4,
                'Historical' => 5,
                'Inductive' => 6,
                'Deductive' => 7,
            ],
        ],
    ]);
});

describe('domain conflict and governance exceptions', function (): void {
    it('returns expected status codes, error codes, context, and API JSON responses', function (
        RuntimeException $exception,
        int $expectedStatus,
        array $expectedContext,
        array $expectedJson,
    ): void {
        $apiRequest = Request::create('/api/v1/test', 'POST');

        $response = $exception->render($apiRequest);

        expect($exception)->toBeInstanceOf(ShouldntReport::class)
            ->and($exception->getCode())->toBe($expectedStatus)
            ->and($exception->context())->toBe($expectedContext)
            ->and($response)->toBeInstanceOf(JsonResponse::class)
            ->and($response->getStatusCode())->toBe($expectedStatus)
            ->and($response->getData(true))->toBe($expectedJson);
    })->with([
        'StaleBaseVersionConflictException' => [
            fn (): RuntimeException => new StaleBaseVersionConflictException(
                versionId: 12,
                baseVersionId: 1,
                latestApprovedVersionId: 2,
            ),
            Response::HTTP_CONFLICT,
            [
                'error_code' => 'STALE_BASE_VERSION',
                'version_id' => 12,
                'base_version_id' => 1,
                'latest_approved_version_id' => 2,
            ],
            [
                'code' => 'STALE_BASE_VERSION',
                'message' => 'The proposed version is based on an outdated approved version.',
            ],
        ],
        'QuestionHasAnswersDeletionException' => [
            fn (): RuntimeException => new QuestionHasAnswersDeletionException(questionId: 42),
            Response::HTTP_CONFLICT,
            [
                'error_code' => 'QUESTION_HAS_ANSWERS',
                'question_id' => 42,
            ],
            [
                'code' => 'QUESTION_HAS_ANSWERS',
                'message' => 'Questions with existing answers cannot be deleted by their author.',
            ],
        ],
        'UnpublishableAnswerException' => [
            fn (): RuntimeException => new UnpublishableAnswerException(
                missingRequirements: ['short_answer', 'methodology_steps'],
                answerId: 7,
            ),
            Response::HTTP_UNPROCESSABLE_ENTITY,
            [
                'error_code' => 'UNPUBLISHABLE_ANSWER',
                'answer_id' => 7,
                'missing_requirements' => ['short_answer', 'methodology_steps'],
            ],
            [
                'code' => 'UNPUBLISHABLE_ANSWER',
                'message' => 'This answer does not meet publication completeness requirements.',
                'errors' => [
                    'answer' => ['short_answer', 'methodology_steps'],
                ],
            ],
        ],
        'DefaultLanguageProtectedException' => [
            fn (): RuntimeException => new DefaultLanguageProtectedException(
                languageId: 1,
                languageCode: 'ar',
            ),
            Response::HTTP_CONFLICT,
            [
                'error_code' => 'DEFAULT_LANGUAGE_PROTECTED',
                'language_id' => 1,
                'language_code' => 'ar',
            ],
            [
                'code' => 'DEFAULT_LANGUAGE_PROTECTED',
                'message' => 'The default platform language cannot be deactivated or deleted.',
            ],
        ],
        'SystemRoleProtectedException' => [
            fn (): RuntimeException => new SystemRoleProtectedException(roleName: 'super-admin'),
            Response::HTTP_CONFLICT,
            [
                'error_code' => 'SYSTEM_ROLE_PROTECTED',
                'role_name' => 'super-admin',
            ],
            [
                'code' => 'SYSTEM_ROLE_PROTECTED',
                'message' => 'System roles cannot be renamed or deleted.',
            ],
        ],
        'LastSuperAdminProtectedException' => [
            fn (): RuntimeException => new LastSuperAdminProtectedException(userId: 99),
            Response::HTTP_CONFLICT,
            [
                'error_code' => 'LAST_SUPER_ADMIN_PROTECTED',
                'user_id' => 99,
            ],
            [
                'code' => 'LAST_SUPER_ADMIN_PROTECTED',
                'message' => 'The last active super-admin cannot be deactivated, anonymized, or stripped of the super-admin role.',
            ],
        ],
    ]);

    it('renders JSON for non-API requests that expect JSON', function (): void {
        $request = Request::create('/admin/roles/1', 'DELETE', server: [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $exception = new SystemRoleProtectedException(roleName: 'admin');

        $response = $exception->render($request);

        expect($response)->toBeInstanceOf(JsonResponse::class)
            ->and($response->getStatusCode())->toBe(Response::HTTP_CONFLICT)
            ->and($response->getData(true))->toBe([
                'code' => 'SYSTEM_ROLE_PROTECTED',
                'message' => 'System roles cannot be renamed or deleted.',
            ]);
    });

    it('defers rendering to Laravel for non-JSON web requests', function (RuntimeException $exception): void {
        $request = Request::create('/questions/1', 'DELETE', server: [
            'HTTP_ACCEPT' => 'text/html',
        ]);

        $response = $exception->render($request);

        expect($response)->toBeFalse();
    })->with([
        'StaleBaseVersionConflictException' => [fn (): RuntimeException => new StaleBaseVersionConflictException],
        'QuestionHasAnswersDeletionException' => [fn (): RuntimeException => new QuestionHasAnswersDeletionException],
        'UnpublishableAnswerException' => [fn (): RuntimeException => new UnpublishableAnswerException],
        'DefaultLanguageProtectedException' => [fn (): RuntimeException => new DefaultLanguageProtectedException],
        'SystemRoleProtectedException' => [fn (): RuntimeException => new SystemRoleProtectedException],
        'LastSuperAdminProtectedException' => [fn (): RuntimeException => new LastSuperAdminProtectedException],
    ]);
});
