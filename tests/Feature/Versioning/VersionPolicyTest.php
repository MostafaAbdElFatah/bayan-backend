<?php

declare(strict_types=1);

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Comments\Models\Comment;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Policies\VersionPolicy;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('VersionPolicy Gate discovery and review scope boundaries', function (): void {
    it('resolves VersionPolicy automatically for Version models and distinguishes versions.review.translations from versions.review.content', function (): void {
        expect(Gate::getPolicyFor(Version::class))->toBeInstanceOf(VersionPolicy::class);

        $arabic = Language::factory()->arabic()->create();
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $translator = User::factory()->translator()->create();
        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $inactiveReviewer = User::factory()->reviewer()->inactive()->create();
        $inactiveSuperAdmin = User::factory()->superAdmin()->inactive()->create();

        $question = Question::factory()->approved()->create();
        $questionTranslation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);
        $answer = Answer::factory()->approved()->create(['question_id' => $question->id]);
        $answerTranslation = AnswerTranslation::factory()->approved()->create([
            'answer_id' => $answer->id,
            'language_id' => $arabic->id,
        ]);
        $step = ResponseMethodologyStep::factory()->create(['answer_id' => $answer->id]);
        $stepTranslation = ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $step->id,
            'language_id' => $arabic->id,
        ]);
        $comment = Comment::factory()->create(['question_id' => $question->id]);
        $category = Category::factory()->forQuestions()->create();
        $categoryTranslation = CategoryTranslation::factory()->approved()->create([
            'category_id' => $category->id,
            'language_id' => $arabic->id,
        ]);
        $tag = Tag::factory()->create();
        $tagTranslation = TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $arabic->id,
        ]);

        expect(Gate::allows('review', Version::class))->toBeFalse()
            ->and(Gate::forUser($contributor)->allows('review', Version::class))->toBeFalse()
            ->and(Gate::forUser($inactiveReviewer)->allows('review', Version::class))->toBeFalse()
            ->and(Gate::forUser($inactiveSuperAdmin)->allows('review', Version::class))->toBeFalse()
            ->and(Gate::forUser($translator)->allows('review', Version::class))->toBeTrue()
            ->and(Gate::forUser($reviewer)->allows('review', Version::class))->toBeTrue()
            ->and(Gate::forUser($admin)->allows('review', Version::class))->toBeTrue()
            ->and(Gate::forUser($superAdmin)->allows('review', Version::class))->toBeTrue();

        $translationTargets = [
            $questionTranslation,
            $answerTranslation,
            $stepTranslation,
            $categoryTranslation,
            $tagTranslation,
        ];

        foreach ($translationTargets as $translationTarget) {
            $translationVersion = Version::factory()->forVersionable($translationTarget)->pending()->create();

            expect(Gate::forUser($translator)->allows('review', $translationVersion))->toBeTrue()
                ->and(Gate::forUser($reviewer)->allows('review', $translationVersion))->toBeTrue()
                ->and(Gate::forUser($admin)->allows('review', $translationVersion))->toBeTrue()
                ->and(Gate::forUser($superAdmin)->allows('review', $translationVersion))->toBeTrue()
                ->and(Gate::forUser($contributor)->allows('review', $translationVersion))->toBeFalse()
                ->and(Gate::forUser($inactiveReviewer)->allows('review', $translationVersion))->toBeFalse();
        }

        $contentTargets = [$question, $answer, $step, $comment];

        foreach ($contentTargets as $contentTarget) {
            $contentVersion = Version::factory()->forVersionable($contentTarget)->pending()->create();

            expect(Gate::forUser($translator)->allows('review', $contentVersion))->toBeFalse()
                ->and(Gate::forUser($contributor)->allows('review', $contentVersion))->toBeFalse()
                ->and(Gate::forUser($reviewer)->allows('review', $contentVersion))->toBeTrue()
                ->and(Gate::forUser($admin)->allows('review', $contentVersion))->toBeTrue()
                ->and(Gate::forUser($superAdmin)->allows('review', $contentVersion))->toBeTrue();
        }
    });
});

describe('VersionPolicy propose ability across permissions and soft-deleted targets', function (): void {
    it('enforces versions.propose vs translations.submit across content edits, translation edits, and new-language translation proposals', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $unprivilegedUser = User::factory()->create();

        $proposeOnlyUser = User::factory()->create();
        $proposeOnlyUser->givePermissionTo(PermissionName::VersionsPropose->value);

        $translationsOnlyUser = User::factory()->create();
        $translationsOnlyUser->givePermissionTo(PermissionName::TranslationsSubmit->value);

        $inactiveContributor = User::factory()->inactive()->create();
        $inactiveContributor->assignRole(RoleName::User->value);

        $question = Question::factory()->approved()->create();
        $translation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);
        $deletedQuestion = Question::factory()->approved()->create();
        $deletedQuestion->delete();

        expect(Gate::allows('propose', Version::class))->toBeFalse()
            ->and(Gate::forUser($unprivilegedUser)->allows('propose', Version::class))->toBeFalse()
            ->and(Gate::forUser($inactiveContributor)->allows('propose', Version::class))->toBeFalse()
            ->and(Gate::forUser($proposeOnlyUser)->allows('propose', Version::class))->toBeTrue()
            ->and(Gate::forUser($translationsOnlyUser)->allows('propose', Version::class))->toBeTrue();

        expect(Gate::forUser($proposeOnlyUser)->allows('propose', [Version::class, $question, false]))->toBeTrue()
            ->and(Gate::forUser($proposeOnlyUser)->allows('propose', [Version::class, $translation, false]))->toBeTrue()
            ->and(Gate::forUser($proposeOnlyUser)->allows('propose', [Version::class, 'question_translation', true]))->toBeFalse();

        expect(Gate::forUser($translationsOnlyUser)->allows('propose', [Version::class, $question, false]))->toBeFalse()
            ->and(Gate::forUser($translationsOnlyUser)->allows('propose', [Version::class, 'answer', false]))->toBeFalse()
            ->and(Gate::forUser($translationsOnlyUser)->allows('propose', [Version::class, $translation, false]))->toBeTrue()
            ->and(Gate::forUser($translationsOnlyUser)->allows('propose', [Version::class, 'question_translation', true]))->toBeTrue()
            ->and(Gate::forUser($translationsOnlyUser)->allows('propose', [Version::class, 'question', true]))->toBeFalse();

        expect(Gate::forUser($proposeOnlyUser)->allows('propose', [Version::class, $deletedQuestion, false]))->toBeFalse();

        $sampleVersion = Version::factory()->forVersionable($question)->approved()->create();
        $policy = new VersionPolicy;
        expect($policy->propose($proposeOnlyUser, null, true))->toBeFalse()
            ->and($policy->propose($translationsOnlyUser, null, true))->toBeTrue()
            ->and($policy->propose($proposeOnlyUser, $sampleVersion, false))->toBeFalse()
            ->and($policy->propose($proposeOnlyUser, 'unknown_entity', false))->toBeFalse()
            ->and($policy->review($proposeOnlyUser, 'unknown_entity'))->toBeFalse();
    });
});

describe('VersionPolicy viewHistory and viewSnapshot abilities (FR-015 & FR-020)', function (): void {
    it('allows public history and approved snapshots on published targets while restricting unapproved and soft-deleted targets by ownership and moderation scope', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        $submitterB = User::factory()->create();
        $submitterB->assignRole(RoleName::User->value);

        $peerUser = User::factory()->create();
        $peerUser->assignRole(RoleName::User->value);

        $translator = User::factory()->translator()->create();
        $reviewer = User::factory()->reviewer()->create();

        $approvedQuestion = Question::factory()->approved()->create(['user_id' => $author->id]);
        $approvedTranslation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $approvedQuestion->id,
            'language_id' => $arabic->id,
            'translated_by' => $author->id,
        ]);

        $approvedVersion = Version::factory()->forVersionable($approvedTranslation)->approved()->create([
            'version_number' => 1,
            'submitted_by' => $author->id,
        ]);
        $pendingTranslationVersion = Version::factory()->forVersionable($approvedTranslation)->pending()->create([
            'version_number' => 2,
            'base_version_id' => $approvedVersion->id,
            'submitted_by' => $submitterB->id,
        ]);
        $pendingQuestionVersion = Version::factory()->forVersionable($approvedQuestion)->pending()->create([
            'version_number' => 2,
            'submitted_by' => $submitterB->id,
        ]);

        expect(Gate::allows('viewHistory', [Version::class, $approvedTranslation]))->toBeTrue()
            ->and(Gate::allows('viewSnapshot', $approvedVersion))->toBeTrue()
            ->and(Gate::allows('viewSnapshot', $pendingTranslationVersion))->toBeFalse();

        expect(Gate::forUser($peerUser)->allows('viewSnapshot', $approvedVersion))->toBeTrue()
            ->and(Gate::forUser($peerUser)->allows('viewSnapshot', $pendingTranslationVersion))->toBeFalse()
            ->and(Gate::forUser($submitterB)->allows('viewSnapshot', $pendingTranslationVersion))->toBeTrue()
            ->and(Gate::forUser($translator)->allows('viewSnapshot', $pendingTranslationVersion))->toBeTrue()
            ->and(Gate::forUser($translator)->allows('viewSnapshot', $pendingQuestionVersion))->toBeFalse()
            ->and(Gate::forUser($reviewer)->allows('viewSnapshot', $pendingQuestionVersion))->toBeTrue();

        $pendingQuestion = Question::factory()->pending()->create(['user_id' => $author->id]);
        expect(Gate::allows('viewHistory', [Version::class, $pendingQuestion]))->toBeFalse()
            ->and(Gate::forUser($peerUser)->allows('viewHistory', [Version::class, $pendingQuestion]))->toBeFalse()
            ->and(Gate::forUser($translator)->allows('viewHistory', [Version::class, $pendingQuestion]))->toBeFalse()
            ->and(Gate::forUser($author)->allows('viewHistory', [Version::class, $pendingQuestion]))->toBeTrue()
            ->and(Gate::forUser($reviewer)->allows('viewHistory', [Version::class, $pendingQuestion]))->toBeTrue();

        $deletedAnswer = Answer::factory()->approved()->create([
            'question_id' => $approvedQuestion->id,
            'user_id' => $author->id,
        ]);
        $deletedAnswer->delete();

        expect(Gate::allows('viewHistory', [Version::class, $deletedAnswer]))->toBeFalse()
            ->and(Gate::forUser($author)->allows('viewHistory', [Version::class, $deletedAnswer]))->toBeFalse()
            ->and(Gate::forUser($translator)->allows('viewHistory', [Version::class, $deletedAnswer]))->toBeFalse()
            ->and(Gate::forUser($reviewer)->allows('viewHistory', [Version::class, $deletedAnswer]))->toBeTrue();

        $deletedAnswerVersion = Version::factory()->forVersionable($deletedAnswer)->approved()->create([
            'version_number' => 1,
            'submitted_by' => $author->id,
        ]);
        $deletedAnswerVersion->setRelation('versionable', $deletedAnswer);

        expect(Gate::allows('viewSnapshot', $deletedAnswerVersion))->toBeFalse()
            ->and(Gate::forUser($reviewer)->allows('viewSnapshot', $deletedAnswerVersion))->toBeTrue()
            ->and(Gate::allows('viewHistory', $approvedVersion))->toBeTrue()
            ->and(Gate::allows('viewHistory', $deletedAnswerVersion))->toBeFalse()
            ->and(Gate::forUser($reviewer)->allows('viewHistory', $deletedAnswerVersion))->toBeTrue();

        $pendingAnswer = Answer::factory()->pending()->create([
            'question_id' => $approvedQuestion->id,
            'user_id' => $author->id,
        ]);
        $pendingStep = ResponseMethodologyStep::factory()->create(['answer_id' => $pendingAnswer->id]);
        $pendingStepTranslation = ResponseMethodologyStepTranslation::factory()->pending()->create([
            'step_id' => $pendingStep->id,
            'language_id' => $arabic->id,
            'translated_by' => $submitterB->id,
        ]);

        expect(Gate::allows('viewHistory', [Version::class, $pendingStep]))->toBeFalse()
            ->and(Gate::forUser($author)->allows('viewHistory', [Version::class, $pendingStep]))->toBeTrue()
            ->and(Gate::forUser($author)->allows('viewHistory', [Version::class, $pendingStepTranslation]))->toBeTrue()
            ->and(Gate::forUser($submitterB)->allows('viewHistory', [Version::class, $pendingStepTranslation]))->toBeTrue()
            ->and(Gate::forUser($peerUser)->allows('viewHistory', [Version::class, $pendingStepTranslation]))->toBeFalse();
    });
});
