<?php

declare(strict_types=1);

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Models\VersionComment;
use App\Features\Versioning\Resources\VersionHistoryResource;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('VersionHistoryResource defense-in-depth redaction (FR-015)', function (): void {
    it('redacts unapproved snapshot bodies and private review comments when serialized directly for unauthorized viewers', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $submitter = User::factory()->create(['name' => 'Submitter']);
        $submitter->assignRole(RoleName::User->value);

        $peerUser = User::factory()->create(['name' => 'Peer Reader']);
        $peerUser->assignRole(RoleName::User->value);

        $reviewer = User::factory()->reviewer()->create(['name' => 'Scholar Reviewer']);

        $question = Question::factory()->approved()->create();
        $translation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);

        $pendingVersion = Version::factory()->forVersionable($translation)->pending()->create([
            'version_number' => 2,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'CONFIDENTIAL_PENDING_TITLE',
                'body' => 'CONFIDENTIAL_PENDING_BODY',
            ],
            'submitted_by' => $submitter->id,
        ]);
        VersionComment::factory()->changeRequest()->create([
            'version_id' => $pendingVersion->id,
            'user_id' => $reviewer->id,
            'body' => 'CONFIDENTIAL_REVIEWER_NOTE',
        ]);
        $pendingVersion->load(['submitter', 'reviewer', 'comments.author']);

        $guestRequest = Request::create('/api/v1/versions/question_translation/1', 'GET');
        $guestPayload = (new VersionHistoryResource($pendingVersion))->toArray($guestRequest);

        expect($guestPayload['snapshot'])->toBeNull()
            ->and($guestPayload['comments'])->toBe([]);

        $peerRequest = Request::create('/api/v1/versions/question_translation/1', 'GET');
        $peerRequest->setUserResolver(static fn (): User => $peerUser);
        $peerPayload = (new VersionHistoryResource($pendingVersion))->toArray($peerRequest);

        expect($peerPayload['snapshot'])->toBeNull()
            ->and($peerPayload['comments'])->toBe([]);

        $submitterRequest = Request::create('/api/v1/versions/question_translation/1', 'GET');
        $submitterRequest->setUserResolver(static fn (): User => $submitter);
        $submitterPayload = (new VersionHistoryResource($pendingVersion))->toArray($submitterRequest);

        expect($submitterPayload['snapshot'])->toMatchArray([
            'title' => 'CONFIDENTIAL_PENDING_TITLE',
        ])->and($submitterPayload['comments'])->toHaveCount(1)
            ->and($submitterPayload['comments'][0]['body'])->toBe('CONFIDENTIAL_REVIEWER_NOTE');

        $approvedVersion = Version::factory()->forVersionable($translation)->approved()->create([
            'version_number' => 1,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'PUBLIC_APPROVED_TITLE',
                'body' => 'PUBLIC_APPROVED_BODY',
            ],
            'submitted_by' => $submitter->id,
            'reviewed_by' => $reviewer->id,
        ]);
        VersionComment::factory()->general()->create([
            'version_id' => $approvedVersion->id,
            'user_id' => $reviewer->id,
            'body' => 'PUBLIC_EDITORIAL_NOTE',
        ]);
        VersionComment::factory()->changeRequest()->create([
            'version_id' => $approvedVersion->id,
            'user_id' => $reviewer->id,
            'body' => 'HISTORICAL_PRIVATE_CHANGE_REQUEST',
        ]);
        $approvedVersion->load(['submitter', 'reviewer', 'comments.author']);

        $guestApprovedPayload = (new VersionHistoryResource($approvedVersion))->toArray($guestRequest);

        expect($guestApprovedPayload['snapshot'])->toMatchArray([
            'title' => 'PUBLIC_APPROVED_TITLE',
        ])->and($guestApprovedPayload['comments'])->toHaveCount(1)
            ->and($guestApprovedPayload['comments'][0]['body'])->toBe('PUBLIC_EDITORIAL_NOTE');
    });
});

describe('Inertia web version proposal endpoint and deferred revisionSummary prop', function (): void {
    it('queues non-destructive edits and new-language translations via POST /versions and exposes deferred revisionSummary on questions/show', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();

        $contributor = User::factory()->create(['email_verified_at' => now()]);
        $contributor->assignRole(RoleName::User->value);

        $question = Question::factory()->approved()->create(['user_id' => $contributor->id]);
        $arabicQuestionTranslation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'العنوان العربي المنشور',
            'body' => 'نص السؤال العربي المنشور قبل اقتراح التعديل.',
            'translated_by' => $contributor->id,
        ]);
        $questionTransV1 = Version::factory()->forVersionable($arabicQuestionTranslation)->approved()->create([
            'version_number' => 1,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => $arabicQuestionTranslation->title,
                'body' => $arabicQuestionTranslation->body,
            ],
            'submitted_by' => $contributor->id,
        ]);

        $answer = Answer::factory()->approved()->create(['question_id' => $question->id]);
        $arabicAnswerTranslation = AnswerTranslation::factory()->approved()->create([
            'answer_id' => $answer->id,
            'language_id' => $arabic->id,
            'short_answer' => 'الخلاصة المنشورة.',
            'detailed_answer' => 'التفصيل المنشور.',
        ]);
        $answerTransV1 = Version::factory()->forVersionable($arabicAnswerTranslation)->approved()->create([
            'version_number' => 1,
            'snapshot' => [
                'language_id' => $arabic->id,
                'short_answer' => $arabicAnswerTranslation->short_answer,
                'detailed_answer' => $arabicAnswerTranslation->detailed_answer,
            ],
        ]);

        $this->actingAs($contributor)
            ->from("/questions/{$question->id}")
            ->post('/versions', [
                'versionable_type' => 'question_translation',
                'versionable_id' => $arabicQuestionTranslation->id,
                'parent_id' => null,
                'base_version_id' => $questionTransV1->id,
                'snapshot' => [
                    'language_id' => $arabic->id,
                    'title' => 'عنوان عربي مقترح عبر الدرج التفاعلي',
                    'body' => 'نص عربي مقترح يبقى قيد المراجعة دون تعديل السجل الحي.',
                ],
            ])
            ->assertRedirect("/questions/{$question->id}");

        expect($arabicQuestionTranslation->fresh()?->title)->toBe('العنوان العربي المنشور');

        $this->assertDatabaseHas('versions', [
            'versionable_type' => 'question_translation',
            'versionable_id' => $arabicQuestionTranslation->id,
            'version_number' => 2,
            'base_version_id' => $questionTransV1->id,
            'status' => VersionStatus::Pending->value,
            'submitted_by' => $contributor->id,
        ]);

        $this->actingAs($contributor)
            ->from("/questions/{$question->id}")
            ->post('/versions', [
                'versionable_type' => 'answer_translation',
                'versionable_id' => null,
                'parent_id' => $answer->id,
                'base_version_id' => null,
                'snapshot' => [
                    'language_id' => $english->id,
                    'short_answer' => 'Proposed English short answer.',
                    'detailed_answer' => 'Proposed English detailed answer awaiting review.',
                ],
            ])
            ->assertRedirect("/questions/{$question->id}");

        $pendingEnglishAnswerTranslation = AnswerTranslation::query()
            ->where('answer_id', $answer->id)
            ->where('language_id', $english->id)
            ->firstOrFail();

        expect($pendingEnglishAnswerTranslation->status)->toBe(ContentStatus::Pending);

        $this->get("/questions/{$question->id}?lang=ar")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('questions/show')
                ->missing('revisionSummary')
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->where(
                        "revisionSummary.question_translation.{$arabicQuestionTranslation->id}.latest_approved_version_id",
                        $questionTransV1->id,
                    )
                    ->where(
                        "revisionSummary.answer_translation.{$arabicAnswerTranslation->id}.latest_approved_version_id",
                        $answerTransV1->id,
                    )
                    ->where("revisionSummary.answer_available_languages.{$answer->id}", ['ar']),
                ),
            );

        $this->actingAs($contributor)
            ->get("/versions/question_translation/{$arabicQuestionTranslation->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('versions/history')
                ->where('target.versionable_type', 'question_translation')
                ->where('target.question_id', $question->id)
                ->has('versions.data', 2),
            );

        app('auth')->forgetGuards();

        $this->get("/versions/question_translation/{$arabicQuestionTranslation->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('versions/history')
                ->where('target.versionable_type', 'question_translation')
                ->where('target.question_id', $question->id)
                ->has('versions.data', 1),
            );
    });
});
