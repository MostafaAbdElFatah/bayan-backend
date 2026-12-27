<?php

declare(strict_types=1);

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Comments\Models\Comment;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Models\VersionComment;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\TextDirection;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TaxonomySeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

describe('User authored and reviewed relations', function (): void {
    it('loads authored and reviewed content, comments, versions, and version comments', function (): void {
        $author = User::factory()->create();
        $reviewer = User::factory()->reviewer()->create();
        $language = Language::factory()->arabic()->create();

        $question = Question::factory()->approved()->create([
            'user_id' => $author->id,
            'reviewed_by' => $reviewer->id,
        ]);
        $answer = Answer::factory()->approved()->create([
            'question_id' => $question->id,
            'user_id' => $author->id,
            'reviewed_by' => $reviewer->id,
        ]);
        $comment = Comment::factory()->create([
            'question_id' => $question->id,
            'user_id' => $author->id,
            'language_code' => $language->code,
        ]);
        $version = Version::factory()
            ->forVersionable($question)
            ->approved()
            ->create([
                'submitted_by' => $author->id,
                'reviewed_by' => $reviewer->id,
            ]);
        $versionComment = VersionComment::factory()->changeRequest()->create([
            'version_id' => $version->id,
            'user_id' => $reviewer->id,
        ]);

        expect($author->authoredQuestions->pluck('id')->all())->toBe([$question->id])
            ->and($reviewer->reviewedQuestions->pluck('id')->all())->toBe([$question->id])
            ->and($author->authoredAnswers->pluck('id')->all())->toBe([$answer->id])
            ->and($reviewer->reviewedAnswers->pluck('id')->all())->toBe([$answer->id])
            ->and($author->comments->pluck('id')->all())->toBe([$comment->id])
            ->and($author->submittedVersions->pluck('id')->all())->toBe([$version->id])
            ->and($reviewer->reviewedVersions->pluck('id')->all())->toBe([$version->id])
            ->and($reviewer->versionComments->pluck('id')->all())->toBe([$versionComment->id]);
    });
});

describe('Domain factories and states', function (): void {
    beforeEach(function (): void {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    });

    it('creates users with role and lifecycle status states', function (): void {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $reviewer = User::factory()->reviewer()->create();
        $translator = User::factory()->translator()->create();
        $inactive = User::factory()->inactive()->create();
        $anonymized = User::factory()->anonymized()->create();

        expect($superAdmin->hasRole(RoleName::SuperAdmin->value))->toBeTrue()
            ->and($admin->hasRole(RoleName::Admin->value))->toBeTrue()
            ->and($reviewer->hasRole(RoleName::Reviewer->value))->toBeTrue()
            ->and($translator->hasRole(RoleName::Translator->value))->toBeTrue()
            ->and($inactive->isActive())->toBeFalse()
            ->and($inactive->isAnonymized())->toBeFalse()
            ->and($anonymized->isActive())->toBeFalse()
            ->and($anonymized->isAnonymized())->toBeTrue()
            ->and($anonymized->email)->toEndWith('@anonymized.local');
    });

    it('creates multiple languages safely and supports taxonomy and content factory states', function (): void {
        $languages = Language::factory()->count(2)->create();
        $defaultArabic = Language::factory()->arabic()->create();
        $inactiveLanguage = Language::factory()->inactive()->create();

        $questionCategory = Category::factory()->forQuestions()->create();
        $answerCategory = Category::factory()->forAnswers()->create();
        $categoryTranslationPending = CategoryTranslation::factory()->pending()->create([
            'category_id' => $questionCategory->id,
            'language_id' => $defaultArabic->id,
        ]);
        $categoryTranslationRejected = CategoryTranslation::factory()->rejected()->create([
            'category_id' => $answerCategory->id,
            'language_id' => $defaultArabic->id,
        ]);

        $tag = Tag::factory()->create();
        $tagTranslation = TagTranslation::factory()->pending()->create([
            'tag_id' => $tag->id,
            'language_id' => $defaultArabic->id,
        ]);

        $question = Question::factory()->approved()->create();
        $questionTranslation = QuestionTranslation::factory()->rejected()->create([
            'question_id' => $question->id,
            'language_id' => $defaultArabic->id,
        ]);
        $answer = Answer::factory()->pending()->create(['question_id' => $question->id]);
        $answerTranslation = AnswerTranslation::factory()->approved()->create([
            'answer_id' => $answer->id,
            'language_id' => $defaultArabic->id,
        ]);
        $step = ResponseMethodologyStep::factory()->create(['answer_id' => $answer->id]);
        $stepTranslation = ResponseMethodologyStepTranslation::factory()->pending()->create([
            'step_id' => $step->id,
            'language_id' => $defaultArabic->id,
        ]);
        $comment = Comment::factory()->create(['question_id' => $question->id]);
        $versionPending = Version::factory()->forVersionable($questionTranslation)->pending()->create();
        $versionRejected = Version::factory()->forVersionable($answerTranslation)->rejected()->create();
        $versionComment = VersionComment::factory()->rejection()->create(['version_id' => $versionRejected->id]);

        expect($languages)->toHaveCount(2)
            ->and($defaultArabic->is_default)->toBeTrue()
            ->and($defaultArabic->direction)->toBe(TextDirection::Rtl)
            ->and($inactiveLanguage->is_active)->toBeFalse()
            ->and($questionCategory->type)->toBe(CategoryType::Question)
            ->and($answerCategory->type)->toBe(CategoryType::Answer)
            ->and($categoryTranslationPending->status)->toBe(ContentStatus::Pending)
            ->and($categoryTranslationRejected->status)->toBe(ContentStatus::Rejected)
            ->and($tagTranslation->status)->toBe(ContentStatus::Pending)
            ->and($question->status)->toBe(ContentStatus::Approved)
            ->and($questionTranslation->status)->toBe(ContentStatus::Rejected)
            ->and($answer->status)->toBe(ContentStatus::Pending)
            ->and($answerTranslation->status)->toBe(ContentStatus::Approved)
            ->and($stepTranslation->status)->toBe(ContentStatus::Pending)
            ->and($comment->language)->not->toBeNull()
            ->and($versionPending->status)->toBe(VersionStatus::Pending)
            ->and($versionPending->versionable_type)->toBe('question_translation')
            ->and($versionRejected->status)->toBe(VersionStatus::Rejected)
            ->and($versionComment->comment_type)->toBe(VersionCommentType::Rejection);
    });
});

describe('RoleAndPermissionSeeder', function (): void {
    it('seeds all 19 permissions and 5 baseline roles repeatably and flushes cache', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(RoleAndPermissionSeeder::class);

        expect(Permission::query()->count())->toBe(count(PermissionName::cases()))
            ->and(Role::query()->count())->toBe(count(RoleName::cases()));

        $userRole = Role::findByName(RoleName::User->value, 'web');
        $translatorRole = Role::findByName(RoleName::Translator->value, 'web');
        $reviewerRole = Role::findByName(RoleName::Reviewer->value, 'web');
        $adminRole = Role::findByName(RoleName::Admin->value, 'web');
        $superAdminRole = Role::findByName(RoleName::SuperAdmin->value, 'web');

        expect($userRole->hasPermissionTo(PermissionName::QuestionsSubmit->value))->toBeTrue()
            ->and($userRole->hasPermissionTo(PermissionName::TranslationsReview->value))->toBeFalse()
            ->and($translatorRole->hasPermissionTo(PermissionName::TranslationsReview->value))->toBeTrue()
            ->and($translatorRole->hasPermissionTo(PermissionName::VersionsReviewTranslations->value))->toBeTrue()
            ->and($translatorRole->hasPermissionTo(PermissionName::AnswersModerate->value))->toBeFalse()
            ->and($reviewerRole->hasPermissionTo(PermissionName::AnswersModerate->value))->toBeTrue()
            ->and($reviewerRole->hasPermissionTo(PermissionName::VersionsReviewContent->value))->toBeTrue()
            ->and($reviewerRole->hasPermissionTo(PermissionName::AnswersPublish->value))->toBeFalse()
            ->and($adminRole->hasPermissionTo(PermissionName::AnswersPublish->value))->toBeTrue()
            ->and($adminRole->hasPermissionTo(PermissionName::UsersManage->value))->toBeTrue()
            ->and($adminRole->hasPermissionTo(PermissionName::RolesManage->value))->toBeFalse()
            ->and($superAdminRole->permissions)->toHaveCount(count(PermissionName::cases()));
    });
});

describe('LanguageSeeder and TaxonomySeeder', function (): void {
    it('seeds Arabic default RTL and English LTR languages repeatably', function (): void {
        $this->seed(LanguageSeeder::class);
        $this->seed(LanguageSeeder::class);

        expect(Language::query()->count())->toBe(2)
            ->and(Language::query()->default()->first()?->code)->toBe('ar')
            ->and(Language::query()->default()->first()?->direction)->toBe(TextDirection::Rtl)
            ->and(Language::query()->where('code', 'en')->first()?->direction)->toBe(TextDirection::Ltr)
            ->and(Language::query()->where('code', 'en')->first()?->is_default)->toBeFalse();
    });

    it('seeds hierarchical categories and tags with approved bilingual translations repeatably', function (): void {
        $this->seed(TaxonomySeeder::class);
        $this->seed(TaxonomySeeder::class);

        $childCategory = Category::query()->where('slug', 'existence-of-god')->first();

        expect(Category::query()->count())->toBe(5)
            ->and(CategoryTranslation::query()->count())->toBe(10)
            ->and(Tag::query()->count())->toBe(5)
            ->and(TagTranslation::query()->count())->toBe(10)
            ->and($childCategory?->parent?->slug)->toBe('creed-and-faith')
            ->and(CategoryTranslation::query()->where('status', '!=', ContentStatus::Approved->value)->count())->toBe(0)
            ->and(TagTranslation::query()->where('status', '!=', ContentStatus::Approved->value)->count())->toBe(0);
    });
});
