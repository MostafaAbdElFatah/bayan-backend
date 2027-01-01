<?php

declare(strict_types=1);

namespace App\Features\Questions\Controllers;

use App\Features\Questions\DTOs\SearchFilterData;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Resources\QuestionDetailResource;
use App\Features\Questions\Resources\QuestionSummaryResource;
use App\Features\Questions\Services\PublishedQuestionDetailService;
use App\Features\Questions\Services\SearchKnowledgeBaseService;
use App\Shared\Services\ActiveLanguageResolver;
use App\Shared\Services\PaginationResolver;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PublicQuestionController
{
    public function __construct(
        private readonly ActiveLanguageResolver $activeLanguageResolver,
        private readonly PaginationResolver $paginationResolver,
        private readonly SearchKnowledgeBaseService $searchKnowledgeBaseService,
        private readonly PublishedQuestionDetailService $publishedQuestionDetailService,
    ) {}

    /**
     * Render the public Inertia discovery & 4-vector search page strictly scoped to approved active-language items.
     */
    public function index(Request $request): Response
    {
        $activeLanguage = $this->activeLanguageResolver->resolvePayload($request);
        $activeLanguageId = $activeLanguage['id'] ?? null;
        $filters = SearchFilterData::fromRequest(
            $request,
            $activeLanguageId ?? 0,
            $this->paginationResolver,
        );

        $questions = $this->searchKnowledgeBaseService->search($filters);

        return Inertia::render('questions/index', [
            'questions' => QuestionSummaryResource::collectionForLanguage($questions, $activeLanguageId),
            'categories' => $this->publishedQuestionDetailService->getQuestionCategoryTree($activeLanguageId),
            'tags' => $this->publishedQuestionDetailService->getTagFilterOptions($activeLanguageId),
            'filters' => [
                'q' => $filters->q,
                'category' => $filters->categorySlug,
                'category_slug' => $filters->categorySlug,
                'tag' => $filters->tagSlug,
                'tag_slug' => $filters->tagSlug,
                'sort' => $filters->sort,
            ],
        ]);
    }

    /**
     * Render the published question detail page with Q3 fallback notice and deferred related questions and comments.
     */
    public function show(Request $request, Question $question): Response
    {
        $activeLanguage = $this->activeLanguageResolver->resolvePayload($request);
        $activeLanguageId = $activeLanguage['id'] ?? null;

        $displayedTranslation = $this->publishedQuestionDetailService->resolveDisplayableTranslation(
            $question,
            $activeLanguageId,
        );
        abort_if($displayedTranslation === null, 404);

        /**
         * @var array{
         *     detail: array<string, mixed>,
         *     meta: array{
         *         active_language: array{code: string, direction: string, is_default: bool}|null,
         *         fallback_applied: bool,
         *         requested_language_code: string|null,
         *         displayed_language_code: string|null,
         *     },
         * }|null $corePayload
         */
        $corePayload = null;

        $resolveCorePayload = function () use (
            &$corePayload,
            $question,
            $displayedTranslation,
            $activeLanguage,
            $request,
        ): array {
            if ($corePayload !== null) {
                return $corePayload;
            }

            $this->publishedQuestionDetailService->loadCoreDetailRelations($question, $displayedTranslation);

            $detailResource = (new QuestionDetailResource($question))
                ->withActiveLanguagePayload($activeLanguage);

            return $corePayload = [
                'detail' => $detailResource->resolve($request),
                'meta' => $detailResource->with($request)['meta'],
            ];
        };

        return Inertia::render('questions/show', [
            'question' => static function () use ($resolveCorePayload, $question, $request): array {
                $resolvedDetail = $resolveCorePayload()['detail'];

                return [
                    'id' => $resolvedDetail['id'],
                    'status' => $resolvedDetail['status'],
                    'author' => $resolvedDetail['author'] ?? null,
                    'translation' => $resolvedDetail['translation'],
                    'available_languages' => $resolvedDetail['available_languages'],
                    'categories' => $resolvedDetail['categories'],
                    'tags' => $resolvedDetail['tags'],
                    'created_at' => $question->created_at?->toIso8601ZuluString(),
                    'can_delete' => $request->user()?->can('delete', $question) ?? false,
                ];
            },
            'fallbackNotice' => static function () use ($resolveCorePayload): array {
                $resolvedMeta = $resolveCorePayload()['meta'];

                return [
                    'applied' => $resolvedMeta['fallback_applied'],
                    'requestedCode' => $resolvedMeta['requested_language_code'],
                    'displayedCode' => $resolvedMeta['displayed_language_code'],
                ];
            },
            'answers' => static fn (): mixed => $resolveCorePayload()['detail']['answers'],
            'relatedQuestions' => Inertia::defer(function () use (
                $question,
                $displayedTranslation,
                $activeLanguage,
                $request,
            ): array {
                $this->publishedQuestionDetailService->loadRelatedQuestions($question, $displayedTranslation);

                $resolved = (new QuestionDetailResource($question))
                    ->withActiveLanguagePayload($activeLanguage)
                    ->resolve($request);

                /** @var list<array{id: int, title: string|null}> $relatedQuestions */
                $relatedQuestions = $resolved['related_questions'];

                return $relatedQuestions;
            }),
            'comments' => Inertia::defer(function () use ($question, $activeLanguage, $request): array {
                $this->publishedQuestionDetailService->loadComments($question);

                $resolved = (new QuestionDetailResource($question))
                    ->withActiveLanguagePayload($activeLanguage)
                    ->resolve($request);

                /** @var list<array<string, mixed>> $comments */
                $comments = $resolved['comments'];

                return $comments;
            }),
            'revisionSummary' => Inertia::defer(
                fn (): array => $this->publishedQuestionDetailService->loadRevisionSummary(
                    $question,
                    $displayedTranslation,
                ),
            ),
        ]);
    }
}
