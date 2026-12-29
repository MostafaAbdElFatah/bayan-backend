<?php

declare(strict_types=1);

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Exceptions\UnpublishableAnswerException;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\ContentStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('Clarification Q5 Answer Publication Completeness Gate', function (): void {
    it('blocks direct official answer publication (422) when methodology steps are omitted even for an admin holding answers.publish', function (): void {
        $english = Language::factory()->english()->default()->create();
        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $english->id,
        ]);

        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->postJson("/api/v1/questions/{$question->id}/answers", [
            'language_id' => $english->id,
            'short_answer' => 'Official concise summary missing methodology steps.',
            'detailed_answer' => 'Official detailed answer attempting direct publication without any methodology steps.',
            'publish_immediately' => true,
            'steps' => [],
        ]);

        $response->assertUnprocessable();
        expect(Answer::query()->where('status', ContentStatus::Approved->value)->count())->toBe(0);
    });

    it('blocks reviewer approval (422 UNPUBLISHABLE_ANSWER) when a pending answer lacks methodology steps, short_answer, or detailed_answer, then succeeds once complete', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);

        $contributor = User::factory()->create();
        $reviewer = User::factory()->reviewer()->create();

        $answer = Answer::factory()->pending()->create([
            'question_id' => $question->id,
            'user_id' => $contributor->id,
        ]);
        $translation = AnswerTranslation::factory()->pending()->create([
            'answer_id' => $answer->id,
            'language_id' => $arabic->id,
            'short_answer' => 'خلاصة علمية مركزة.',
            'detailed_answer' => 'بيان علمي مفصل موثق بالمصادر المعتمدة [Ref: المصدر الأول ص15].',
            'translated_by' => $contributor->id,
        ]);
        Version::factory()->forVersionable($answer)->pending()->create([
            'version_number' => 1,
            'submitted_by' => $contributor->id,
        ]);
        Version::factory()->forVersionable($translation)->pending()->create([
            'version_number' => 1,
            'submitted_by' => $contributor->id,
        ]);

        $missingStepsResponse = $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/answers/{$answer->id}/approve");

        $missingStepsResponse->assertUnprocessable()
            ->assertJsonPath('code', UnpublishableAnswerException::ERROR_CODE)
            ->assertJsonPath('errors.answer', ['methodology_steps']);

        expect($answer->fresh()?->status)->toBe(ContentStatus::Pending);

        $step = ResponseMethodologyStep::factory()->create([
            'answer_id' => $answer->id,
            'methodology_type' => MethodologyType::Deductive,
            'step_order' => 1,
        ]);
        $stepTranslation = ResponseMethodologyStepTranslation::factory()->pending()->create([
            'step_id' => $step->id,
            'language_id' => $arabic->id,
            'name' => 'تحرير المقدمة الكلية',
            'description' => 'ضبط القاعدة الكلية واستخلاص النتيجة اللازمة عنها.',
            'translated_by' => $contributor->id,
        ]);
        Version::factory()->forVersionable($step)->pending()->create([
            'version_number' => 1,
            'submitted_by' => $contributor->id,
        ]);
        Version::factory()->forVersionable($stepTranslation)->pending()->create([
            'version_number' => 1,
            'submitted_by' => $contributor->id,
        ]);

        $translation->update(['short_answer' => '   ']);

        $blankShortAnswerResponse = $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/answers/{$answer->id}/approve");

        $blankShortAnswerResponse->assertUnprocessable()
            ->assertJsonPath('code', UnpublishableAnswerException::ERROR_CODE)
            ->assertJsonPath('errors.answer', ['short_answer']);

        expect($answer->fresh()?->status)->toBe(ContentStatus::Pending);

        $translation->update(['short_answer' => 'خلاصة علمية مركزة مستوفية لشروط النشر.']);

        $approvedResponse = $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/answers/{$answer->id}/approve");

        $approvedResponse->assertOk();

        expect($answer->fresh()?->status)->toBe(ContentStatus::Approved);
        expect($answer->fresh()?->reviewed_by)->toBe($reviewer->id);
        expect($translation->fresh()?->status)->toBe(ContentStatus::Approved);
        expect($stepTranslation->fresh()?->status)->toBe(ContentStatus::Approved);
    });
});
