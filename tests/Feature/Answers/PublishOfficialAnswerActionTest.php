<?php

declare(strict_types=1);

use App\Features\Answers\Actions\PublishOfficialAnswer;
use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Exceptions\UnpublishableAnswerException;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Categories\Models\Category;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('PublishOfficialAnswer direct publication workflow', function (): void {
    it('publishes an approved answer directly with reviewer attribution, sorted steps, approved Version #1 snapshots, hydrated relations, and zero notifications', function (): void {
        Notification::fake();

        $english = Language::factory()->english()->default()->create();
        $firstCategory = Category::factory()->forAnswers()->create();
        $secondCategory = Category::factory()->forAnswers()->create();
        $question = Question::factory()->approved()->create();
        $admin = User::factory()->admin()->create(['name' => 'Dr. Official Editor']);

        $answer = (new PublishOfficialAnswer)->handle($admin, $question, [
            'language_id' => $english->id,
            'short_answer' => 'Deduction preserves truth necessarily while induction generalizes probabilistically.',
            'detailed_answer' => 'In deductive arguments the conclusion follows strictly from premises [Ref: Logic I.1], unlike inductive generalization.',
            'category_ids' => [$secondCategory->id, $firstCategory->id, $secondCategory->id],
            'steps' => [
                [
                    'step_order' => 2,
                    'methodology_type' => MethodologyType::Deductive,
                    'name' => 'Test deductive necessity',
                    'description' => 'Verify whether premises preclude a false conclusion.',
                ],
                [
                    'step_order' => 1,
                    'methodology_type' => (string) MethodologyType::Comparative->value,
                    'name' => 'Contrast inferential structures',
                    'description' => 'Compare formal entailment with empirical extrapolation.',
                ],
            ],
        ]);

        expect($answer->status)->toBe(ContentStatus::Approved);
        expect($answer->user_id)->toBe($admin->id);
        expect($answer->reviewed_by)->toBe($admin->id);
        expect($answer->reviewed_at)->not->toBeNull();
        expect($answer->relationLoaded('author'))->toBeTrue();
        expect($answer->relationLoaded('translations'))->toBeTrue();
        expect($answer->getRelation('translations'))->toBeInstanceOf(EloquentCollection::class);
        expect($answer->relationLoaded('methodologySteps'))->toBeTrue();
        expect($answer->getRelation('methodologySteps'))->toBeInstanceOf(EloquentCollection::class);

        $hydratedSteps = $answer->getRelation('methodologySteps');
        expect($hydratedSteps)->toHaveCount(2);
        expect($hydratedSteps[0]->step_order)->toBe(1);
        expect($hydratedSteps[1]->step_order)->toBe(2);

        $translation = AnswerTranslation::query()->where('answer_id', $answer->id)->firstOrFail();
        expect($translation->status)->toBe(ContentStatus::Approved);
        expect($translation->translated_by)->toBe($admin->id);
        expect($translation->reviewed_by)->toBe($admin->id);
        expect($translation->reviewed_at)->not->toBeNull();

        $steps = ResponseMethodologyStep::query()
            ->where('answer_id', $answer->id)
            ->orderBy('step_order')
            ->get();

        expect($steps)->toHaveCount(2);
        expect($steps[0]->methodology_type)->toBe(MethodologyType::Comparative);

        $stepTranslation = ResponseMethodologyStepTranslation::query()
            ->where('step_id', $steps[0]->id)
            ->firstOrFail();
        expect($stepTranslation->status)->toBe(ContentStatus::Approved);
        expect($stepTranslation->reviewed_by)->toBe($admin->id);

        $expectedCategories = [$firstCategory->id, $secondCategory->id];
        sort($expectedCategories);

        $answerVersion = Version::query()
            ->where('versionable_type', 'answer')
            ->where('versionable_id', $answer->id)
            ->firstOrFail();

        expect($answerVersion->version_number)->toBe(1);
        expect($answerVersion->status)->toBe(VersionStatus::Approved);
        expect($answerVersion->submitted_by)->toBe($admin->id);
        expect($answerVersion->reviewed_by)->toBe($admin->id);
        expect($answerVersion->reviewed_at)->not->toBeNull();
        expect($answerVersion->snapshot)->toBe(['category_ids' => $expectedCategories]);

        $this->assertDatabaseCount('versions', 6);
        expect(Version::query()->where('status', VersionStatus::Approved->value)->count())->toBe(6);

        Notification::assertNothingSent();
    });

    it('enforces the Clarification Q5 completeness gate and rolls back all writes when incomplete', function (array $incompletePayload, array $expectedMissing): void {
        Notification::fake();

        $english = Language::factory()->english()->default()->create();
        $category = Category::factory()->forAnswers()->create();
        $question = Question::factory()->approved()->create();
        $admin = User::factory()->admin()->create();

        $payload = [
            'language_id' => $english->id,
            'category_ids' => [$category->id],
            ...$incompletePayload,
        ];

        try {
            (new PublishOfficialAnswer)->handle($admin, $question, $payload);
            $this->fail('Expected UnpublishableAnswerException.');
        } catch (UnpublishableAnswerException $exception) {
            expect($exception->missingRequirements)->toBe($expectedMissing);
        }

        $this->assertDatabaseCount('answers', 0);
        $this->assertDatabaseCount('answer_translations', 0);
        $this->assertDatabaseCount('categorizables', 0);
        $this->assertDatabaseCount('response_methodology_steps', 0);
        $this->assertDatabaseCount('response_methodology_step_translations', 0);
        $this->assertDatabaseCount('versions', 0);
        Notification::assertNothingSent();
    })->with([
        'empty methodology steps' => [
            [
                'short_answer' => 'Concise summary.',
                'detailed_answer' => 'Detailed cited answer.',
                'steps' => [],
            ],
            ['methodology_steps'],
        ],
        'blank short answer and detailed answer' => [
            [
                'short_answer' => '   ',
                'detailed_answer' => "\n\t",
                'steps' => [
                    [
                        'step_order' => 1,
                        'methodology_type' => MethodologyType::Analytical,
                        'name' => 'Analyze',
                        'description' => 'Detailed analysis step.',
                    ],
                ],
            ],
            ['short_answer', 'detailed_answer'],
        ],
        'blank step translation name' => [
            [
                'short_answer' => 'Concise summary.',
                'detailed_answer' => 'Detailed cited answer.',
                'steps' => [
                    [
                        'step_order' => 1,
                        'methodology_type' => MethodologyType::Analytical,
                        'name' => '   ',
                        'description' => 'Valid step description.',
                    ],
                ],
            ],
            ['methodology_steps'],
        ],
    ]);
});

describe('PublishOfficialAnswer authorization and question availability guards', function (): void {
    it('requires answers.publish and enforces 404/403 guards on trashed or unapproved target questions', function (): void {
        Notification::fake();

        $english = Language::factory()->english()->default()->create();
        $approvedQuestion = Question::factory()->approved()->create();
        $pendingQuestion = Question::factory()->pending()->create();
        $deletedQuestion = Question::factory()->approved()->create();
        $deletedQuestion->delete();

        $regularUser = User::factory()->create();
        $regularUser->assignRole(RoleName::User->value);
        $reviewer = User::factory()->reviewer()->create();
        $translator = User::factory()->translator()->create();
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $payload = [
            'language_id' => $english->id,
            'short_answer' => 'Official summary.',
            'detailed_answer' => 'Official detailed answer.',
            'steps' => [
                [
                    'step_order' => 1,
                    'methodology_type' => MethodologyType::Deductive,
                    'name' => 'Verify premise',
                    'description' => 'Confirm formal deduction.',
                ],
            ],
        ];

        foreach ([$regularUser, $reviewer, $translator, $inactiveAdmin] as $deniedActor) {
            expect(fn () => (new PublishOfficialAnswer)->handle($deniedActor, $approvedQuestion, $payload))
                ->toThrow(AuthorizationException::class);
        }

        try {
            (new PublishOfficialAnswer)->handle($superAdmin, $deletedQuestion, $payload);
            $this->fail('Expected 404 AuthorizationException for soft-deleted question.');
        } catch (AuthorizationException $exception) {
            expect($exception->response()?->status())->toBe(HttpResponse::HTTP_NOT_FOUND);
        }

        try {
            (new PublishOfficialAnswer)->handle($superAdmin, $pendingQuestion, $payload);
            $this->fail('Expected non-404 AuthorizationException for viewable pending question.');
        } catch (AuthorizationException $exception) {
            expect($exception->response()?->status())->not->toBe(HttpResponse::HTTP_NOT_FOUND);
        }

        expect(Answer::query()->count())->toBe(0);
        Notification::assertNothingSent();
    });
});
