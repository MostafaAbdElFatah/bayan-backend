<?php

declare(strict_types=1);

use App\Features\Answers\Models\Answer;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Requests\RejectSubmissionRequest;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

/**
 * Build a RejectSubmissionRequest bound to an optional authenticated user, target submission, and payload.
 *
 * @param  array<string, mixed>  $payload
 */
function makeRejectSubmissionRequest(
    ?User $user,
    Question|Answer|null $target = null,
    array $payload = [],
): RejectSubmissionRequest {
    $uri = $target instanceof Answer
        ? '/api/v1/admin/moderation/answers/1/reject'
        : '/api/v1/admin/moderation/questions/1/reject';

    $request = RejectSubmissionRequest::create($uri, 'POST', $payload);
    $request->setContainer(app())->setRedirector(app('redirect'));
    $request->setUserResolver(static fn (): ?User => $user);

    if ($target !== null) {
        $parameterName = $target instanceof Answer ? 'answer' : 'question';
        $route = new Route('POST', "/api/v1/admin/moderation/{$parameterName}s/{{$parameterName}}/reject", static fn (): null => null);
        $route->bind($request);
        $route->setParameter($parameterName, $target);
        $request->setRouteResolver(static fn (): Route => $route);
    }

    return $request;
}

describe('RejectSubmissionRequest authorization', function (): void {
    it('fails closed when unauthenticated or missing a bound submission target', function (): void {
        $reviewer = User::factory()->reviewer()->create();
        $question = Question::factory()->pending()->create();

        expect(makeRejectSubmissionRequest(null, $question)->authorize()->allowed())->toBeFalse();
        expect(makeRejectSubmissionRequest($reviewer)->authorize()->allowed())->toBeFalse();
    });

    it('authorizes active question moderators on non-trashed questions and denies unauthorized, inactive, or trashed targets', function (): void {
        $question = Question::factory()->pending()->create();
        $deletedQuestion = Question::factory()->pending()->create();
        $deletedQuestion->delete();

        $questionsModerator = User::factory()->create();
        $questionsModerator->givePermissionTo(PermissionName::QuestionsModerate->value);

        $answersOnlyModerator = User::factory()->create();
        $answersOnlyModerator->givePermissionTo(PermissionName::AnswersModerate->value);

        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $translator = User::factory()->translator()->create();
        $regularUser = User::factory()->create();
        $regularUser->assignRole(RoleName::User->value);

        $inactiveReviewer = User::factory()->reviewer()->inactive()->create();
        $inactiveSuperAdmin = User::factory()->superAdmin()->inactive()->create();

        expect(makeRejectSubmissionRequest($questionsModerator, $question)->authorize()->allowed())->toBeTrue();
        expect(makeRejectSubmissionRequest($reviewer, $question)->authorize()->allowed())->toBeTrue();
        expect(makeRejectSubmissionRequest($admin, $question)->authorize()->allowed())->toBeTrue();
        expect(makeRejectSubmissionRequest($superAdmin, $question)->authorize()->allowed())->toBeTrue();

        expect(makeRejectSubmissionRequest($answersOnlyModerator, $question)->authorize()->allowed())->toBeFalse();
        expect(makeRejectSubmissionRequest($translator, $question)->authorize()->allowed())->toBeFalse();
        expect(makeRejectSubmissionRequest($regularUser, $question)->authorize()->allowed())->toBeFalse();
        expect(makeRejectSubmissionRequest($inactiveReviewer, $question)->authorize()->allowed())->toBeFalse();
        expect(makeRejectSubmissionRequest($inactiveSuperAdmin, $question)->authorize()->allowed())->toBeFalse();
        expect(makeRejectSubmissionRequest($reviewer, $deletedQuestion)->authorize()->allowed())->toBeFalse();
        expect(makeRejectSubmissionRequest($superAdmin, $deletedQuestion)->authorize()->allowed())->toBeFalse();
    });

    it('authorizes active answer moderators on non-trashed answers and denies unauthorized, inactive, or trashed targets', function (): void {
        $answer = Answer::factory()->pending()->create();
        $deletedAnswer = Answer::factory()->pending()->create();
        $deletedAnswer->delete();

        $answersModerator = User::factory()->create();
        $answersModerator->givePermissionTo(PermissionName::AnswersModerate->value);

        $questionsOnlyModerator = User::factory()->create();
        $questionsOnlyModerator->givePermissionTo(PermissionName::QuestionsModerate->value);

        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $translator = User::factory()->translator()->create();
        $regularUser = User::factory()->create();
        $regularUser->assignRole(RoleName::User->value);

        $inactiveReviewer = User::factory()->reviewer()->inactive()->create();
        $inactiveSuperAdmin = User::factory()->superAdmin()->inactive()->create();

        expect(makeRejectSubmissionRequest($answersModerator, $answer)->authorize()->allowed())->toBeTrue();
        expect(makeRejectSubmissionRequest($reviewer, $answer)->authorize()->allowed())->toBeTrue();
        expect(makeRejectSubmissionRequest($admin, $answer)->authorize()->allowed())->toBeTrue();
        expect(makeRejectSubmissionRequest($superAdmin, $answer)->authorize()->allowed())->toBeTrue();

        expect(makeRejectSubmissionRequest($questionsOnlyModerator, $answer)->authorize()->allowed())->toBeFalse();
        expect(makeRejectSubmissionRequest($translator, $answer)->authorize()->allowed())->toBeFalse();
        expect(makeRejectSubmissionRequest($regularUser, $answer)->authorize()->allowed())->toBeFalse();
        expect(makeRejectSubmissionRequest($inactiveReviewer, $answer)->authorize()->allowed())->toBeFalse();
        expect(makeRejectSubmissionRequest($inactiveSuperAdmin, $answer)->authorize()->allowed())->toBeFalse();
        expect(makeRejectSubmissionRequest($reviewer, $deletedAnswer)->authorize()->allowed())->toBeFalse();
        expect(makeRejectSubmissionRequest($superAdmin, $deletedAnswer)->authorize()->allowed())->toBeFalse();
    });
});

describe('RejectSubmissionRequest validation, normalization, and privilege-attribute stripping', function (): void {
    it('accepts change_request and rejection wire strings, integer backing values, numeric strings, and enum instances', function (mixed $commentType, VersionCommentType $expected): void {
        $validator = Validator::make([
            'comment_type' => $commentType,
            'body' => 'يرجى توثيق المصدر العلمي برقم الجزء والصفحة قبل إعادة الإرسال.',
        ], (new RejectSubmissionRequest)->rules());

        expect($validator->passes())->toBeTrue();

        $request = makeRejectSubmissionRequest(
            User::factory()->reviewer()->create(),
            Question::factory()->pending()->create(),
            [
                'comment_type' => $commentType,
                'body' => '  Please cite the primary source volume and page number clearly.  ',
            ],
        );

        $request->validateResolved();

        expect($request->commentType())->toBe($expected);
        expect($request->validated('body'))->toBe('Please cite the primary source volume and page number clearly.');
    })->with([
        'rejection wire string' => ['rejection', VersionCommentType::Rejection],
        'change_request wire string' => ['change_request', VersionCommentType::ChangeRequest],
        'rejection integer' => [VersionCommentType::Rejection->value, VersionCommentType::Rejection],
        'change_request integer' => [VersionCommentType::ChangeRequest->value, VersionCommentType::ChangeRequest],
        'rejection numeric string' => [(string) VersionCommentType::Rejection->value, VersionCommentType::Rejection],
        'change_request numeric string' => [(string) VersionCommentType::ChangeRequest->value, VersionCommentType::ChangeRequest],
        'rejection enum case' => [VersionCommentType::Rejection, VersionCommentType::Rejection],
        'change_request enum case' => [VersionCommentType::ChangeRequest, VersionCommentType::ChangeRequest],
    ]);

    it('rejects general comments, invalid comment types, empty payloads, short/padded/oversized bodies, and prohibited privilege fields', function (): void {
        $otherUser = User::factory()->create();

        $emptyValidator = Validator::make([], (new RejectSubmissionRequest)->rules());
        expect($emptyValidator->fails())->toBeTrue();
        expect($emptyValidator->errors()->keys())->toEqualCanonicalizing(['comment_type', 'body']);

        foreach (['general', 0, '0', VersionCommentType::General, 'unknown', 99, true, ['rejection']] as $invalidType) {
            $typeValidator = Validator::make([
                'comment_type' => $invalidType,
                'body' => 'Valid rejection feedback exceeding minimum length.',
            ], (new RejectSubmissionRequest)->rules());

            expect($typeValidator->fails())->toBeTrue();
            expect($typeValidator->errors()->keys())->toBe(['comment_type']);
        }

        $shortBodyRequest = makeRejectSubmissionRequest(
            User::factory()->reviewer()->create(),
            Question::factory()->pending()->create(),
            [
                'comment_type' => 'rejection',
                'body' => '   Short   ',
            ],
        );

        expect(fn () => $shortBodyRequest->validateResolved())->toThrow(ValidationException::class);

        $whitespaceValidator = Validator::make([
            'comment_type' => 'rejection',
            'body' => str_repeat(' ', 15),
        ], (new RejectSubmissionRequest)->rules());
        expect($whitespaceValidator->fails())->toBeTrue();
        expect($whitespaceValidator->errors()->keys())->toBe(['body']);

        $oversizedValidator = Validator::make([
            'comment_type' => 'change_request',
            'body' => str_repeat('a', 5001),
        ], (new RejectSubmissionRequest)->rules());
        expect($oversizedValidator->fails())->toBeTrue();
        expect($oversizedValidator->errors()->keys())->toBe(['body']);

        $prohibitedValidator = Validator::make([
            'comment_type' => 'rejection',
            'body' => 'Valid rejection reason attempting privilege injection.',
            'user_id' => $otherUser->id,
            'version_id' => 10,
            'status' => ContentStatus::Approved->value,
            'role' => RoleName::Admin->value,
            'roles' => [RoleName::Admin->value],
            'permissions' => [PermissionName::AnswersModerate->value],
            'reviewed_by' => $otherUser->id,
            'reviewed_at' => now()->toIso8601String(),
        ], (new RejectSubmissionRequest)->rules());

        expect($prohibitedValidator->fails())->toBeTrue();
        expect($prohibitedValidator->errors()->keys())->toEqualCanonicalizing([
            'user_id',
            'version_id',
            'status',
            'role',
            'roles',
            'permissions',
            'reviewed_by',
            'reviewed_at',
        ]);
    });

    it('strips null prohibited keys from validated data', function (): void {
        $validator = Validator::make([
            'comment_type' => 'rejection',
            'body' => 'المحتوى مكرر نصاً ومضموناً مع مدخل منشور مسبقاً.',
            'user_id' => null,
            'version_id' => null,
            'roles' => [],
        ], (new RejectSubmissionRequest)->rules());

        expect($validator->passes())->toBeTrue();
        expect($validator->validated())->toBe([
            'comment_type' => 'rejection',
            'body' => 'المحتوى مكرر نصاً ومضموناً مع مدخل منشور مسبقاً.',
        ]);
    });
});
