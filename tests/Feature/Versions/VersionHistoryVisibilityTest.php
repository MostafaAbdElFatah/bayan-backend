<?php

declare(strict_types=1);

use App\Features\Answers\Models\Answer;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Models\VersionComment;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

/**
 * Seed a target with approved v1, pending v2 (submitterB), and rejected v3 (submitterC) plus typed VersionComments.
 *
 * @return array{
 *     v1: Version,
 *     v2: Version,
 *     v3: Version,
 *     submitterB: User,
 *     submitterC: User,
 * }
 */
function seedThreeVersionLineage(
    Question|QuestionTranslation|Answer $target,
    array $approvedSnapshot,
    array $pendingSnapshot,
    array $rejectedSnapshot,
    User $author,
    User $reviewer,
): array {
    $submitterB = User::factory()->create(['name' => 'Submitter B']);
    $submitterB->assignRole(RoleName::User->value);

    $submitterC = User::factory()->create(['name' => 'Submitter C']);
    $submitterC->assignRole(RoleName::User->value);

    $v1 = Version::factory()->forVersionable($target)->approved()->create([
        'version_number' => 1,
        'base_version_id' => null,
        'snapshot' => $approvedSnapshot,
        'submitted_by' => $author->id,
        'reviewed_by' => $reviewer->id,
    ]);
    VersionComment::factory()->general()->create([
        'version_id' => $v1->id,
        'user_id' => $reviewer->id,
        'body' => 'APPROVED_V1_PUBLIC_NOTE',
    ]);

    $v2 = Version::factory()->forVersionable($target)->pending()->create([
        'version_number' => 2,
        'base_version_id' => $v1->id,
        'snapshot' => $pendingSnapshot,
        'submitted_by' => $submitterB->id,
    ]);
    VersionComment::factory()->changeRequest()->create([
        'version_id' => $v2->id,
        'user_id' => $reviewer->id,
        'body' => 'PRIVATE_V2_CHANGE_REQUEST_SECRET',
    ]);

    $v3 = Version::factory()->forVersionable($target)->rejected()->create([
        'version_number' => 3,
        'base_version_id' => $v1->id,
        'snapshot' => $rejectedSnapshot,
        'submitted_by' => $submitterC->id,
        'reviewed_by' => $reviewer->id,
    ]);
    VersionComment::factory()->rejection()->create([
        'version_id' => $v3->id,
        'user_id' => $reviewer->id,
        'body' => 'PRIVATE_V3_REJECTION_SECRET',
    ]);

    return [
        'v1' => $v1,
        'v2' => $v2,
        'v3' => $v3,
        'submitterB' => $submitterB,
        'submitterC' => $submitterC,
    ];
}

describe('Role and permission-scoped revision history visibility (FR-015)', function (): void {
    it('shows only approved revision metadata to guests and unrelated users while exposing own proposals to their submitter', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $author = User::factory()->create();
        $peerUser = User::factory()->create();
        $peerUser->assignRole(RoleName::User->value);
        $reviewer = User::factory()->reviewer()->create();

        $question = Question::factory()->approved()->create(['user_id' => $author->id]);
        $translation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'Approved Title v1',
            'body' => 'Approved body content v1.',
            'translated_by' => $author->id,
        ]);

        ['submitterB' => $submitterB] = seedThreeVersionLineage(
            $translation,
            ['language_id' => $arabic->id, 'title' => 'Approved Title v1', 'body' => 'Approved body content v1.'],
            ['language_id' => $arabic->id, 'title' => 'SECRET_PENDING_V2_TITLE', 'body' => 'SECRET_PENDING_V2_BODY'],
            ['language_id' => $arabic->id, 'title' => 'SECRET_REJECTED_V3_TITLE', 'body' => 'SECRET_REJECTED_V3_BODY'],
            $author,
            $reviewer,
        );

        $guestResponse = $this->getJson("/api/v1/versions/question_translation/{$translation->id}");
        $guestResponse->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.version_number', 1)
            ->assertJsonPath('data.0.status', VersionStatus::Approved->wireValue());

        $guestBody = $guestResponse->getContent() ?: '';
        expect($guestBody)
            ->not->toContain('SECRET_PENDING_V2_TITLE')
            ->not->toContain('SECRET_REJECTED_V3_TITLE')
            ->not->toContain('PRIVATE_V2_CHANGE_REQUEST_SECRET')
            ->not->toContain('PRIVATE_V3_REJECTION_SECRET');

        $peerResponse = $this->actingAs($peerUser)
            ->getJson("/api/v1/versions/question_translation/{$translation->id}");
        $peerResponse->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.version_number', 1);

        $peerBody = $peerResponse->getContent() ?: '';
        expect($peerBody)
            ->not->toContain('SECRET_PENDING_V2_TITLE')
            ->not->toContain('SECRET_REJECTED_V3_TITLE')
            ->not->toContain('PRIVATE_V2_CHANGE_REQUEST_SECRET')
            ->not->toContain('PRIVATE_V3_REJECTION_SECRET');

        $submitterResponse = $this->actingAs($submitterB)
            ->getJson("/api/v1/versions/question_translation/{$translation->id}");
        $submitterResponse->assertOk()
            ->assertJsonCount(2, 'data');

        $submitterNumbers = collect($submitterResponse->json('data'))->pluck('version_number')->sort()->values()->all();
        expect($submitterNumbers)->toBe([1, 2]);

        $submitterBody = $submitterResponse->getContent() ?: '';
        expect($submitterBody)
            ->toContain('SECRET_PENDING_V2_TITLE')
            ->toContain('PRIVATE_V2_CHANGE_REQUEST_SECRET')
            ->not->toContain('SECRET_REJECTED_V3_TITLE')
            ->not->toContain('PRIVATE_V3_REJECTION_SECRET');
    });

    it('grants translators full visibility on *_translation histories while restricting non-translation histories to content reviewers', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $author = User::factory()->create();
        $translator = User::factory()->translator()->create();
        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $question = Question::factory()->approved()->create(['user_id' => $author->id]);
        $translation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'translated_by' => $author->id,
        ]);

        seedThreeVersionLineage(
            $translation,
            ['language_id' => $arabic->id, 'title' => 'Approved Title', 'body' => 'Approved Body'],
            ['language_id' => $arabic->id, 'title' => 'TRANS_PENDING_V2', 'body' => 'Pending translation body'],
            ['language_id' => $arabic->id, 'title' => 'TRANS_REJECTED_V3', 'body' => 'Rejected translation body'],
            $author,
            $reviewer,
        );

        foreach ([$translator, $reviewer, $admin, $superAdmin] as $actor) {
            $response = $this->actingAs($actor)
                ->getJson("/api/v1/versions/question_translation/{$translation->id}");

            $response->assertOk()->assertJsonCount(3, 'data');
        }

        seedThreeVersionLineage(
            $question,
            ['category_ids' => [], 'tag_ids' => []],
            ['category_ids' => [1], 'tag_ids' => []],
            ['category_ids' => [], 'tag_ids' => [2]],
            $author,
            $reviewer,
        );

        $translatorQuestionHistory = $this->actingAs($translator)
            ->getJson("/api/v1/versions/question/{$question->id}");

        $translatorQuestionHistory->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.version_number', 1);

        expect($translatorQuestionHistory->getContent() ?: '')
            ->not->toContain('PRIVATE_V2_CHANGE_REQUEST_SECRET')
            ->not->toContain('PRIVATE_V3_REJECTION_SECRET');

        foreach ([$reviewer, $admin, $superAdmin] as $contentModerator) {
            $this->actingAs($contentModerator)
                ->getJson("/api/v1/versions/question/{$question->id}")
                ->assertOk()
                ->assertJsonCount(3, 'data');
        }
    });
});

describe('Anti-enumeration, soft-deleted audit preservation (FR-020), and Inertia history view', function (): void {
    it('returns 404 for unknown types/IDs, hides pending and soft-deleted targets from guests, and preserves history for moderators', function (): void {
        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);
        $peerUser = User::factory()->create();
        $peerUser->assignRole(RoleName::User->value);
        $reviewer = User::factory()->reviewer()->create();

        $this->getJson('/api/v1/versions/nonexistent_type/1')->assertNotFound();
        $this->getJson('/api/v1/versions/question/999999')->assertNotFound();

        $pendingQuestion = Question::factory()->pending()->create(['user_id' => $author->id]);
        Version::factory()->forVersionable($pendingQuestion)->pending()->create([
            'version_number' => 1,
            'submitted_by' => $author->id,
        ]);

        $this->getJson("/api/v1/versions/question/{$pendingQuestion->id}")->assertNotFound();
        $this->actingAs($peerUser)->getJson("/api/v1/versions/question/{$pendingQuestion->id}")->assertNotFound();
        $this->actingAs($author)->getJson("/api/v1/versions/question/{$pendingQuestion->id}")->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($reviewer)->getJson("/api/v1/versions/question/{$pendingQuestion->id}")->assertOk()->assertJsonCount(1, 'data');

        $deletedAnswer = Answer::factory()->approved()->create(['user_id' => $author->id]);
        Version::factory()->forVersionable($deletedAnswer)->approved()->create([
            'version_number' => 1,
            'submitted_by' => $author->id,
        ]);
        $deletedAnswer->delete();

        app('auth')->forgetGuards();

        $this->getJson("/api/v1/versions/answer/{$deletedAnswer->id}")->assertNotFound();
        $this->actingAs($peerUser)->getJson("/api/v1/versions/answer/{$deletedAnswer->id}")->assertNotFound();
        $this->actingAs($reviewer)->getJson("/api/v1/versions/answer/{$deletedAnswer->id}")->assertOk()->assertJsonCount(1, 'data');
    });

    it('renders the versions/history Inertia page with role-scoped revision counts', function (): void {
        config()->set('inertia.testing.ensure_pages_exist', false);

        $arabic = Language::factory()->arabic()->default()->create();
        $author = User::factory()->create();
        $reviewer = User::factory()->reviewer()->create();

        $question = Question::factory()->approved()->create(['user_id' => $author->id]);
        $translation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'translated_by' => $author->id,
        ]);

        seedThreeVersionLineage(
            $translation,
            ['language_id' => $arabic->id, 'title' => 'Approved v1', 'body' => 'Approved body'],
            ['language_id' => $arabic->id, 'title' => 'Pending v2', 'body' => 'Pending body'],
            ['language_id' => $arabic->id, 'title' => 'Rejected v3', 'body' => 'Rejected body'],
            $author,
            $reviewer,
        );

        $this->get("/versions/question_translation/{$translation->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('versions/history')
                ->has('versions.data', 1),
            );

        $this->actingAs($reviewer)
            ->get("/versions/question_translation/{$translation->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('versions/history')
                ->has('versions.data', 3),
            );
    });
});
