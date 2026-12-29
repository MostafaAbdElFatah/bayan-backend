<?php

declare(strict_types=1);

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Answers\Resources\AnswerResource;
use App\Features\Answers\Resources\MethodologyStepResource;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Comments\Models\Comment;
use App\Features\Comments\Resources\CommentResource;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Questions\Resources\QuestionDetailResource;
use App\Features\Questions\Resources\QuestionSummaryResource;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Shared\Middleware\ResolveActiveLanguage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

function makeLanguageRequest(Language $language, string $uri = '/api/v1/questions'): Request
{
    $request = Request::create($uri, 'GET');
    $request->attributes->set(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE, [
        'id' => $language->id,
        'code' => $language->code,
        'name' => $language->name,
        'direction' => $language->direction->wireValue(),
        'is_default' => $language->is_default,
    ]);

    return $request;
}

describe('MethodologyStepResource, AnswerResource, and CommentResource', function (): void {
    it('serializes ordered methodology steps, dual-tier answer translations, citation anchors, and comments with zero extra queries', function (): void {
        $english = Language::factory()->english()->create();
        $author = User::factory()->create(['name' => 'Dr. Reviewer']);
        $question = Question::factory()->approved()->create();
        $answer = Answer::factory()->approved()->create([
            'question_id' => $question->id,
            'user_id' => $author->id,
        ]);

        AnswerTranslation::factory()->approved()->create([
            'answer_id' => $answer->id,
            'language_id' => $english->id,
            'short_answer' => 'Short summary.',
            'detailed_answer' => 'Detailed proof [Ref: Ibn Hajar, p. 42] and [Ref: Al-Shatibi, vol. 1].',
        ]);

        $stepTwo = ResponseMethodologyStep::factory()->create([
            'answer_id' => $answer->id,
            'methodology_type' => MethodologyType::Analytical,
            'step_order' => 2,
        ]);
        ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $stepTwo->id,
            'language_id' => $english->id,
            'name' => 'Analytical Step',
            'description' => 'Analysis details.',
        ]);

        $stepOne = ResponseMethodologyStep::factory()->create([
            'answer_id' => $answer->id,
            'methodology_type' => MethodologyType::Descriptive,
            'step_order' => 1,
        ]);
        ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $stepOne->id,
            'language_id' => $english->id,
            'name' => 'Descriptive Step',
            'description' => 'Description details.',
        ]);

        $comment = Comment::factory()->create([
            'question_id' => $question->id,
            'user_id' => $author->id,
            'body' => 'Scholarly comment.',
        ]);

        $answer->load(['author', 'translations.language', 'methodologySteps.translations']);
        $stepOne->load('translations');
        $comment->load('author');
        $request = makeLanguageRequest($english);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $stepPayload = (new MethodologyStepResource($stepOne))->resolve($request);
        $answerPayload = (new AnswerResource($answer))->response($request)->getData(true)['data'];
        $commentPayload = (new CommentResource($comment))->resolve($request);
        $queries = DB::getQueryLog();

        DB::disableQueryLog();

        expect($queries)->toBe([])
            ->and($stepPayload)->toBe([
                'id' => $stepOne->id,
                'step_order' => 1,
                'methodology_type' => ['value' => MethodologyType::Descriptive->value, 'key' => 'Descriptive'],
                'name' => 'Descriptive Step',
                'description' => 'Description details.',
            ])
            ->and($answerPayload['translation']['short_answer'])->toBe('Short summary.')
            ->and($answerPayload['translation']['citation_anchors'])->toBe([
                'Ibn Hajar, p. 42',
                'Al-Shatibi, vol. 1',
            ])
            ->and($answerPayload['methodology_steps'])->toHaveCount(2)
            ->and($answerPayload['methodology_steps'][0]['step_order'])->toBe(1)
            ->and($answerPayload['methodology_steps'][1]['step_order'])->toBe(2)
            ->and($commentPayload)->not->toHaveKey('language_code')
            ->and($commentPayload['body'])->toBe('Scholarly comment.')
            ->and($commentPayload['author']['name'])->toBe('Dr. Reviewer');
    });
});

describe('QuestionSummaryResource and QuestionDetailResource', function (): void {
    it('serializes QuestionSummaryResource with optional matched_vectors', function (): void {
        $english = Language::factory()->english()->create();
        $author = User::factory()->create(['name' => 'Ahmad']);
        $question = Question::factory()->approved()->create(['user_id' => $author->id]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $english->id,
            'title' => 'Ontology Question',
            'body' => 'Body text.',
        ]);

        $question->load(['author', 'translations.language']);
        $request = makeLanguageRequest($english);

        $withoutVectors = (new QuestionSummaryResource($question))->response($request)->getData(true)['data'];
        $question->setAttribute('matched_vectors', ['question', 'tag']);
        $withVectors = (new QuestionSummaryResource($question))->response($request)->getData(true)['data'];

        expect($withoutVectors)->not->toHaveKey('matched_vectors')
            ->and($withoutVectors['author']['name'])->toBe('Ahmad')
            ->and($withoutVectors['translation']['title'])->toBe('Ontology Question')
            ->and($withVectors['matched_vectors'])->toBe(['question', 'tag']);
    });

    it('serializes QuestionDetailResource with Q3 default-language fallback metadata and deduplicated related questions', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();
        $author = User::factory()->create(['name' => 'Ahmad']);

        $lowerRelated = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $lowerRelated->id,
            'language_id' => $arabic->id,
            'title' => 'سؤال سابق مرتبط',
        ]);

        $question = Question::factory()->approved()->create(['user_id' => $author->id]);
        $arabicTranslation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'السؤال المعتمد بالعربية',
            'body' => 'نص عربي معتمد.',
        ]);
        QuestionTranslation::factory()->pending()->create([
            'question_id' => $question->id,
            'language_id' => $english->id,
            'title' => 'Hidden Pending English Draft',
        ]);

        $higherRelated = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $higherRelated->id,
            'language_id' => $arabic->id,
            'title' => 'سؤال لاحق مرتبط',
        ]);
        $pendingRelated = Question::factory()->pending()->create();
        QuestionTranslation::factory()->pending()->create([
            'question_id' => $pendingRelated->id,
            'language_id' => $arabic->id,
        ]);

        $lowerRelated->relatedQuestions()->attach($question->id);
        $question->relatedQuestions()->attach([$higherRelated->id, $pendingRelated->id]);

        $category = Category::factory()->forQuestions()->create(['slug' => 'creed']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $category->id,
            'language_id' => $arabic->id,
            'name' => 'العقيدة',
        ]);
        $question->categories()->attach($category->id);

        $tag = Tag::factory()->create(['slug' => 'causality']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $arabic->id,
            'name' => 'السببية',
        ]);
        $question->tags()->attach($tag->id);

        $answer = Answer::factory()->approved()->create(['question_id' => $question->id, 'user_id' => $author->id]);
        AnswerTranslation::factory()->approved()->create([
            'answer_id' => $answer->id,
            'language_id' => $arabic->id,
            'short_answer' => 'إجابة مختصرة.',
            'detailed_answer' => 'تفصيل الإجابة [Ref: المصدر الأول].',
        ]);
        $step = ResponseMethodologyStep::factory()->create([
            'answer_id' => $answer->id,
            'methodology_type' => MethodologyType::Inductive,
            'step_order' => 1,
        ]);
        ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $step->id,
            'language_id' => $arabic->id,
            'name' => 'الاستقراء',
            'description' => 'شرح الاستقراء.',
        ]);

        $question->load([
            'author',
            'translations.language',
            'categories.translations.language',
            'tags.translations.language',
            'relatedQuestions.translations.language',
            'inverseRelatedQuestions.translations.language',
            'answers.author',
            'answers.translations.language',
            'answers.methodologySteps.translations.language',
            'comments.author',
        ]);

        $request = makeLanguageRequest($english, "/api/v1/questions/{$question->id}?lang=en");

        DB::enableQueryLog();
        DB::flushQueryLog();

        $payload = (new QuestionDetailResource($question))->response($request)->getData(true);
        $queries = DB::getQueryLog();

        DB::disableQueryLog();

        expect($queries)->toBe([])
            ->and($payload['data']['translation']['id'])->toBe($arabicTranslation->id)
            ->and($payload['data']['translation']['language']['code'])->toBe('ar')
            ->and($payload['data']['available_languages'])->toBe(['ar'])
            ->and($payload['data']['categories'][0]['name'])->toBe('العقيدة')
            ->and($payload['data']['tags'][0]['name'])->toBe('السببية')
            ->and(collect($payload['data']['related_questions'])->pluck('id')->all())
            ->toEqualCanonicalizing([$lowerRelated->id, $higherRelated->id])
            ->and($payload['data']['answers'][0]['translation']['citation_anchors'])->toBe(['المصدر الأول'])
            ->and($payload['data']['answers'][0]['methodology_steps'][0]['methodology_type'])->toBe([
                'value' => MethodologyType::Inductive->value,
                'key' => 'Inductive',
            ])
            ->and($payload['meta'])->toBe([
                'active_language' => [
                    'code' => 'en',
                    'direction' => 'ltr',
                    'is_default' => false,
                ],
                'fallback_applied' => true,
                'requested_language_code' => 'en',
                'displayed_language_code' => 'ar',
            ]);
    });
});
