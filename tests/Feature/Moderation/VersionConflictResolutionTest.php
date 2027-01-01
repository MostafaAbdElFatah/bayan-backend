<?php

declare(strict_types=1);

use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Exceptions\StaleBaseVersionConflictException;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Notifications\SubmissionReviewedNotification;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('Q2 concurrent stale base_version_id conflict, mandatory rejection comment, and manual merge-resolve', function (): void {
    it('returns 409 STALE_BASE_VERSION when approving a competing proposal after its base version was superseded, enforces 422 on uncommented rejection, and supports change_request rejection', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $submitterA = User::factory()->create(['name' => 'Submitter A']);
        $submitterA->assignRole(RoleName::User->value);
        $submitterB = User::factory()->create(['name' => 'Submitter B']);
        $submitterB->assignRole(RoleName::User->value);
        $reviewer = User::factory()->reviewer()->create(['name' => 'Reviewer One']);

        $question = Question::factory()->approved()->create();
        $translation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'Original V1 Title',
            'body' => 'Original V1 Body',
        ]);

        $v1 = Version::factory()->forVersionable($translation)->approved()->create([
            'version_number' => 1,
            'base_version_id' => null,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'Original V1 Title',
                'body' => 'Original V1 Body',
            ],
        ]);

        $v2 = Version::factory()->forVersionable($translation)->pending()->create([
            'version_number' => 2,
            'base_version_id' => $v1->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'Approved V2 Title',
                'body' => 'Approved V2 Body',
            ],
            'submitted_by' => $submitterA->id,
        ]);

        $v3 = Version::factory()->forVersionable($translation)->pending()->create([
            'version_number' => 3,
            'base_version_id' => $v1->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'Competing Stale V3 Title',
                'body' => 'Competing Stale V3 Body',
            ],
            'submitted_by' => $submitterB->id,
        ]);

        // Approve V2 -> succeeds and promotes V2 to live translation.
        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$v2->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', VersionStatus::Approved->wireValue());

        expect($translation->fresh()?->title)->toBe('Approved V2 Title');

        // Compare endpoint on V3 now exposes has_base_conflict = true.
        $this->actingAs($reviewer)
            ->getJson("/api/v1/admin/moderation/versions/{$v3->id}/compare")
            ->assertOk()
            ->assertJsonPath('data.has_base_conflict', true)
            ->assertJsonPath('data.base_version_id', $v1->id)
            ->assertJsonPath('data.latest_approved_version_id', $v2->id);

        // Attempting to approve stale V3 fails with 409 STALE_BASE_VERSION without overwriting V2!
        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$v3->id}/approve")
            ->assertStatus(409)
            ->assertJsonPath('code', StaleBaseVersionConflictException::ERROR_CODE);

        expect($translation->fresh()?->title)->toBe('Approved V2 Title')
            ->and($v3->fresh()?->status)->toBe(VersionStatus::Pending);

        // Attempting to reject V3 without a comment or with comment_type = general fails with 422!
        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$v3->id}/reject", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['comment_type', 'body']);

        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$v3->id}/reject", [
                'comment_type' => 'general',
                'body' => 'General comments are not allowed as rejection reasons.',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['comment_type']);

        // Reject V3 cleanly with mandatory change_request feedback.
        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$v3->id}/reject", [
                'comment_type' => 'change_request',
                'body' => 'Version #2 was just approved; please rebase your citation improvements on Version #2.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', VersionStatus::Rejected->wireValue());

        $this->assertDatabaseHas('version_comments', [
            'version_id' => $v3->id,
            'user_id' => $reviewer->id,
            'comment_type' => VersionCommentType::ChangeRequest->value,
        ]);

        Notification::assertSentTo(
            $submitterB,
            SubmissionReviewedNotification::class,
            static fn (SubmissionReviewedNotification $notification): bool => $notification->versionId === $v3->id
                && $notification->decision === VersionStatus::Rejected
                && $notification->commentType === VersionCommentType::ChangeRequest,
        );
    });

    it('resolves a stale base_version_id conflict atomically via manual merge-resolve creating approved V4 based on V2 and rejecting stale V3 with explanatory feedback', function (): void {
        Notification::fake();

        $english = Language::factory()->english()->default()->create();
        $submitterB = User::factory()->create(['name' => 'Submitter B']);
        $submitterB->assignRole(RoleName::User->value);
        $reviewer = User::factory()->reviewer()->create(['name' => 'Senior Reviewer']);

        $question = Question::factory()->approved()->create();
        $translation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $english->id,
            'title' => 'V2 Live Title',
            'body' => 'V1 Body untouched in V2',
        ]);

        $v1 = Version::factory()->forVersionable($translation)->approved()->create([
            'version_number' => 1,
            'base_version_id' => null,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => 'V1 Title',
                'body' => 'V1 Body untouched in V2',
            ],
        ]);

        $v2 = Version::factory()->forVersionable($translation)->approved()->create([
            'version_number' => 2,
            'base_version_id' => $v1->id,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => 'V2 Live Title',
                'body' => 'V1 Body untouched in V2',
            ],
        ]);

        $v3Stale = Version::factory()->forVersionable($translation)->pending()->create([
            'version_number' => 3,
            'base_version_id' => $v1->id,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => 'V1 Title',
                'body' => 'V3 Expanded Body With Primary Citations',
            ],
            'submitted_by' => $submitterB->id,
        ]);

        // Merge-resolve without explanatory comment fails with 422.
        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$v3Stale->id}/merge-resolve", [
                'snapshot' => [
                    'language_id' => $english->id,
                    'title' => 'V2 Live Title',
                    'body' => 'V3 Expanded Body With Primary Citations',
                ],
                'body' => 'short',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body']);

        // Execute manual merge-resolve -> creates & approves V4 (base_version_id = V2) and rejects V3 with comment.
        $mergeResponse = $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$v3Stale->id}/merge-resolve", [
                'snapshot' => [
                    'language_id' => $english->id,
                    'title' => 'V2 Live Title',
                    'body' => 'V3 Expanded Body With Primary Citations',
                ],
                'comment_type' => 'change_request',
                'body' => 'Merged your V3 body citations with the newly approved V2 title into Version #4.',
            ]);

        $mergeResponse->assertCreated()
            ->assertJsonPath('data.version_number', 4)
            ->assertJsonPath('data.base_version_id', $v2->id)
            ->assertJsonPath('data.status', VersionStatus::Approved->wireValue())
            ->assertJsonPath('data.reviewed_by', $reviewer->id);

        $freshTranslation = $translation->fresh();
        expect($freshTranslation?->title)->toBe('V2 Live Title')
            ->and($freshTranslation?->body)->toBe('V3 Expanded Body With Primary Citations')
            ->and($v3Stale->fresh()?->status)->toBe(VersionStatus::Rejected);

        $this->assertDatabaseHas('version_comments', [
            'version_id' => $v3Stale->id,
            'user_id' => $reviewer->id,
            'body' => 'Merged your V3 body citations with the newly approved V2 title into Version #4.',
        ]);

        Notification::assertSentTo($submitterB, SubmissionReviewedNotification::class);
    });
});
