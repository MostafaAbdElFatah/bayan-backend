<?php

declare(strict_types=1);

use App\Features\Comments\Models\Comment;
use App\Features\Comments\Requests\StoreCommentRequest;
use App\Features\Comments\Requests\UpdateCommentRequest;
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

describe('StoreCommentRequest authorization and validation', function (): void {
    it('authorizes active comments.create users on approved questions and preserves 404 anti-enumeration denials on deleted or third-party pending questions', function (): void {
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $unprivilegedUser = User::factory()->create();

        $approvedQuestion = Question::factory()->approved()->create();
        $thirdPartyPendingQuestion = Question::factory()->pending()->create();
        $deletedQuestion = Question::factory()->approved()->create();
        $deletedQuestion->delete();

        $makeStoreRequest = static function (?User $user, ?Question $question = null): StoreCommentRequest {
            $request = StoreCommentRequest::create('/api/v1/questions/1/comments', 'POST');
            $request->setUserResolver(static fn (): ?User => $user);

            if ($question !== null) {
                $route = new Route('POST', '/api/v1/questions/{question}/comments', static fn (): null => null);
                $route->bind($request);
                $route->setParameter('question', $question);
                $request->setRouteResolver(static fn (): Route => $route);
            }

            return $request;
        };

        expect($makeStoreRequest(null, $approvedQuestion)->authorize()->allowed())->toBeFalse();
        expect($makeStoreRequest($unprivilegedUser, $approvedQuestion)->authorize()->allowed())->toBeFalse();
        expect($makeStoreRequest($contributor)->authorize()->allowed())->toBeTrue();
        expect($makeStoreRequest($contributor, $approvedQuestion)->authorize()->allowed())->toBeTrue();

        $pendingResponse = $makeStoreRequest($contributor, $thirdPartyPendingQuestion)->authorize();
        expect($pendingResponse->allowed())->toBeFalse();
        expect($pendingResponse->status())->toBe(HttpResponse::HTTP_NOT_FOUND);

        $deletedResponse = $makeStoreRequest($contributor, $deletedQuestion)->authorize();
        expect($deletedResponse->allowed())->toBeFalse();
        expect($deletedResponse->status())->toBe(HttpResponse::HTTP_NOT_FOUND);
    });

    it('validates active language_code, body bounds, and prohibited privilege attributes while stripping null prohibited keys', function (): void {
        Language::factory()->arabic()->create();
        $inactiveLanguage = Language::factory()->inactive()->create(['code' => 'zz']);
        $otherUser = User::factory()->create();

        $validValidator = Validator::make([
            'language_code' => 'ar',
            'body' => 'تعليق علمي موثق بالمصدر والصفحة.',
            'user_id' => null,
            'question_id' => null,
        ], (new StoreCommentRequest)->rules());

        expect($validValidator->passes())->toBeTrue();
        expect($validValidator->validated())->toBe([
            'language_code' => 'ar',
            'body' => 'تعليق علمي موثق بالمصدر والصفحة.',
        ]);

        $invalidValidator = Validator::make([
            'language_code' => $inactiveLanguage->code,
            'body' => str_repeat('a', 5001),
            'user_id' => $otherUser->id,
            'question_id' => 99,
            'status' => ContentStatus::Approved->value,
            'role' => RoleName::Admin->value,
            'roles' => [RoleName::Admin->value],
            'permissions' => [PermissionName::CommentsModerate->value],
            'reviewed_by' => $otherUser->id,
            'reviewed_at' => now()->toIso8601String(),
        ], (new StoreCommentRequest)->rules());

        expect($invalidValidator->fails())->toBeTrue();
        expect($invalidValidator->errors()->keys())->toEqualCanonicalizing([
            'language_code',
            'body',
            'user_id',
            'question_id',
            'status',
            'role',
            'roles',
            'permissions',
            'reviewed_by',
            'reviewed_at',
        ]);
    });
});

describe('UpdateCommentRequest authorization and validation', function (): void {
    it('authorizes active comment authors and comments.moderate actors while denying non-owners, guests, and unbound comments', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $question = Question::factory()->approved()->create();

        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        $intruder = User::factory()->create();
        $intruder->assignRole(RoleName::User->value);

        $reviewer = User::factory()->reviewer()->create();

        $comment = Comment::factory()->create([
            'question_id' => $question->id,
            'user_id' => $author->id,
            'language_code' => $arabic->code,
        ]);

        $makeUpdateRequest = static function (?User $user, ?Comment $targetComment = null): UpdateCommentRequest {
            $request = UpdateCommentRequest::create('/api/v1/comments/1', 'PATCH');
            $request->setUserResolver(static fn (): ?User => $user);

            if ($targetComment !== null) {
                $route = new Route('PATCH', '/api/v1/comments/{comment}', static fn (): null => null);
                $route->bind($request);
                $route->setParameter('comment', $targetComment);
                $request->setRouteResolver(static fn (): Route => $route);
            }

            return $request;
        };

        expect($makeUpdateRequest(null, $comment)->authorize()->allowed())->toBeFalse();
        expect($makeUpdateRequest($author)->authorize()->allowed())->toBeFalse();
        expect($makeUpdateRequest($intruder, $comment)->authorize()->allowed())->toBeFalse();
        expect($makeUpdateRequest($author, $comment)->authorize()->allowed())->toBeTrue();
        expect($makeUpdateRequest($reviewer, $comment)->authorize()->allowed())->toBeTrue();
    });

    it('supports both body-only and language_code-plus-body updates while rejecting invalid inputs and prohibited attributes', function (): void {
        Language::factory()->english()->create();
        $inactiveLanguage = Language::factory()->inactive()->create(['code' => 'zz']);
        $otherUser = User::factory()->create();

        $bodyOnlyValidator = Validator::make([
            'body' => 'Updated body preserving the existing comment language.',
        ], (new UpdateCommentRequest)->rules());

        expect($bodyOnlyValidator->passes())->toBeTrue();
        expect($bodyOnlyValidator->validated())->toBe([
            'body' => 'Updated body preserving the existing comment language.',
        ]);

        $fullUpdateValidator = Validator::make([
            'language_code' => 'en',
            'body' => 'Updated body switching to an active language.',
        ], (new UpdateCommentRequest)->rules());

        expect($fullUpdateValidator->passes())->toBeTrue();

        $invalidUpdateValidator = Validator::make([
            'language_code' => $inactiveLanguage->code,
            'body' => '',
            'user_id' => $otherUser->id,
            'question_id' => 42,
        ], (new UpdateCommentRequest)->rules());

        expect($invalidUpdateValidator->fails())->toBeTrue();
        expect($invalidUpdateValidator->errors()->keys())->toEqualCanonicalizing([
            'language_code',
            'body',
            'user_id',
            'question_id',
        ]);
    });
});
