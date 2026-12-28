<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Categories\Models\Category;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Questions\Models\RelatedQuestion;
use App\Features\Tags\Models\Tag;
use App\Features\Users\Models\User;
use App\Shared\Enums\ContentStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DemoKnowledgeSeeder extends Seeder
{
    /**
     * Seed repeatable bilingual (ar/en) and Arabic-only (Q3 fallback) approved Q&A fixtures.
     */
    public function run(): void
    {
        $arabic = Language::query()->where('code', 'ar')->first();
        $english = Language::query()->where('code', 'en')->first();

        if ($arabic === null || $english === null) {
            $this->call([
                LanguageSeeder::class,
                TaxonomySeeder::class,
            ]);
            $arabic = Language::query()->where('code', 'ar')->firstOrFail();
            $english = Language::query()->where('code', 'en')->firstOrFail();
        }

        if (! Category::query()->where('slug', 'existence-of-god')->exists()) {
            $this->call(TaxonomySeeder::class);
        }

        $author = $this->resolveUser('editor@bayan.local', 'BAYAN Scholar');
        $reviewer = $this->resolveUser('reviewer@bayan.local', 'BAYAN Reviewer');

        $languages = ['ar' => $arabic, 'en' => $english];
        $seededQuestions = [];

        foreach ($this->definitions() as $definition) {
            $question = $this->upsertQuestion($definition, $languages, $author, $reviewer);
            $seededQuestions[$definition['key']] = $question;
        }

        if (isset($seededQuestions['contingency'], $seededQuestions['epistemology'])) {
            $firstId = min($seededQuestions['contingency']->id, $seededQuestions['epistemology']->id);
            $secondId = max($seededQuestions['contingency']->id, $seededQuestions['epistemology']->id);

            RelatedQuestion::query()->firstOrCreate([
                'question_id' => $firstId,
                'related_question_id' => $secondId,
            ]);
        }
    }

    private function resolveUser(string $email, string $name): User
    {
        return User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'email_verified_at' => now(),
                'password' => Hash::make(Str::random(40)),
                'is_active' => true,
            ],
        );
    }

    /**
     * @param  array{
     *     key: string,
     *     categories: list<string>,
     *     tags: list<string>,
     *     translations: array<string, array{title: string, body: string}>,
     *     answer: array{
     *         categories: list<string>,
     *         translations: array<string, array{short_answer: string, detailed_answer: string}>,
     *         steps: list<array{
     *             order: int,
     *             type: MethodologyType,
     *             translations: array<string, array{name: string, description: string}>
     *         }>
     *     }
     * }  $definition
     * @param  array<string, Language>  $languages
     */
    private function upsertQuestion(
        array $definition,
        array $languages,
        User $author,
        User $reviewer,
    ): Question {
        $arabicTitle = $definition['translations']['ar']['title'];

        $existingTranslation = QuestionTranslation::query()
            ->where('language_id', $languages['ar']->id)
            ->where('title', $arabicTitle)
            ->first();

        $reviewedAt = now();

        if ($existingTranslation !== null) {
            $question = Question::query()->findOrFail($existingTranslation->question_id);
        } else {
            $question = Question::query()->create([
                'user_id' => $author->id,
                'status' => ContentStatus::Approved,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $reviewedAt,
            ]);
        }

        foreach ($definition['translations'] as $code => $translation) {
            QuestionTranslation::query()->updateOrCreate(
                [
                    'question_id' => $question->id,
                    'language_id' => $languages[$code]->id,
                ],
                [
                    'title' => $translation['title'],
                    'body' => $translation['body'],
                    'status' => ContentStatus::Approved,
                    'translated_by' => $author->id,
                    'reviewed_by' => $reviewer->id,
                    'reviewed_at' => $reviewedAt,
                ],
            );
        }

        $categoryIds = Category::query()
            ->whereIn('slug', $definition['categories'])
            ->pluck('id')
            ->all();
        $question->categories()->syncWithoutDetaching($categoryIds);

        $tagIds = Tag::query()
            ->whereIn('slug', $definition['tags'])
            ->pluck('id')
            ->all();
        $question->tags()->syncWithoutDetaching($tagIds);

        $answerDefinition = $definition['answer'];
        $answer = Answer::query()->firstOrCreate(
            [
                'question_id' => $question->id,
                'user_id' => $author->id,
            ],
            [
                'status' => ContentStatus::Approved,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $reviewedAt,
            ],
        );

        $answerCategoryIds = Category::query()
            ->whereIn('slug', $answerDefinition['categories'])
            ->pluck('id')
            ->all();
        $answer->categories()->syncWithoutDetaching($answerCategoryIds);

        foreach ($answerDefinition['translations'] as $code => $translation) {
            AnswerTranslation::query()->updateOrCreate(
                [
                    'answer_id' => $answer->id,
                    'language_id' => $languages[$code]->id,
                ],
                [
                    'short_answer' => $translation['short_answer'],
                    'detailed_answer' => $translation['detailed_answer'],
                    'status' => ContentStatus::Approved,
                    'translated_by' => $author->id,
                    'reviewed_by' => $reviewer->id,
                    'reviewed_at' => $reviewedAt,
                ],
            );
        }

        foreach ($answerDefinition['steps'] as $stepDefinition) {
            $step = ResponseMethodologyStep::query()->updateOrCreate(
                [
                    'answer_id' => $answer->id,
                    'step_order' => $stepDefinition['order'],
                ],
                [
                    'methodology_type' => $stepDefinition['type'],
                ],
            );

            foreach ($stepDefinition['translations'] as $code => $translation) {
                ResponseMethodologyStepTranslation::query()->updateOrCreate(
                    [
                        'step_id' => $step->id,
                        'language_id' => $languages[$code]->id,
                    ],
                    [
                        'name' => $translation['name'],
                        'description' => $translation['description'],
                        'status' => ContentStatus::Approved,
                        'translated_by' => $author->id,
                        'reviewed_by' => $reviewer->id,
                        'reviewed_at' => $reviewedAt,
                    ],
                );
            }
        }

        return $question;
    }

    /**
     * @return list<array{
     *     key: string,
     *     categories: list<string>,
     *     tags: list<string>,
     *     translations: array<string, array{title: string, body: string}>,
     *     answer: array{
     *         categories: list<string>,
     *         translations: array<string, array{short_answer: string, detailed_answer: string}>,
     *         steps: list<array{
     *             order: int,
     *             type: MethodologyType,
     *             translations: array<string, array{name: string, description: string}>
     *         }>
     *     }
     * }>
     */
    private function definitions(): array
    {
        return [
            [
                'key' => 'contingency',
                'categories' => ['creed-and-faith', 'existence-of-god'],
                'tags' => ['causality'],
                'translations' => [
                    'ar' => [
                        'title' => 'كيف يثبت دليل الإمكان والوجوب وجود خالق واجب الوجود؟',
                        'body' => 'تساؤل حول التسلسل السببي ولماذا لا يمكن أن تكون الموجودات الممكنة مكتفية بذاتها دون سبب أول واجب الوجود.',
                    ],
                    'en' => [
                        'title' => 'How does the contingency argument establish a Necessary Being?',
                        'body' => 'An inquiry into causal dependence and why contingent beings cannot account for their own existence without a non-contingent cause.',
                    ],
                ],
                'answer' => [
                    'categories' => ['rational-arguments'],
                    'translations' => [
                        'ar' => [
                            'short_answer' => 'كل موجود ممكن يفتقر في وجوده إلى مرجّح خارج عنه، ويمتنع التسلسل إلى ما لا نهاية، فينتهي الأمر ضرورة إلى واجب الوجود.',
                            'detailed_answer' => 'يقوم برهان الإمكان على تحليل طبيعة الممكنات التي يتساوى في حقها الوجود والعدم. وبما أن وجودها واقع فعلياً، فلا بد من مرجّح يختص بوجودها. ولو كان هذا المرجّح ممكناً بدوره واستمر الأمر بلا نهاية للزم الدور أو التسلسل الباطل [Ref: الإشارات والتنبيهات]. لذا يجب انتهاء السلسلة إلى واجب وجود مستقل بذاته.',
                        ],
                        'en' => [
                            'short_answer' => 'Every contingent being depends on an external cause, and an infinite regress of contingent causes cannot ground existence, requiring a Necessary Being.',
                            'detailed_answer' => 'The contingency proof distinguishes between what exists necessarily by its own nature and what depends on conditions external to itself. Because contingent things exist, they require a sufficient explanation. An infinite chain of dependent causes still remains wholly dependent as a totality [Ref: Ibn Sina, al-Isharat]. Therefore, the chain must terminate in a self-sufficient Necessary Being.',
                        ],
                    ],
                    'steps' => [
                        [
                            'order' => 1,
                            'type' => MethodologyType::Analytical,
                            'translations' => [
                                'ar' => [
                                    'name' => 'تحليل مفهوم الإمكان والوجوب',
                                    'description' => 'التفريق الدقيق بين الموجود بذاته والموجود بغيره كمدخل للبرهان.',
                                ],
                                'en' => [
                                    'name' => 'Conceptual Analysis of Contingency',
                                    'description' => 'Distinguishing between intrinsic necessity and external causal dependence.',
                                ],
                            ],
                        ],
                        [
                            'order' => 2,
                            'type' => MethodologyType::Deductive,
                            'translations' => [
                                'ar' => [
                                    'name' => 'الاستنباط المنطقي وبطلان التسلسل',
                                    'description' => 'الانتقال باللزوم العقلي من امتناع التسلسل إلى إثبات واجب الوجود.',
                                ],
                                'en' => [
                                    'name' => 'Deductive Closure Against Regress',
                                    'description' => 'Demonstrating logically why a chain of dependent causes requires a necessary ground.',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'epistemology',
                'categories' => ['philosophy-and-epistemology'],
                'tags' => ['epistemology', 'science'],
                'translations' => [
                    'ar' => [
                        'title' => 'هل يقتصر مصدر المعرفة اليقينية على المنهج التجريبي وحده؟',
                        'body' => 'مناقشة حدود المنهج العلمي التجريبي وموقع المبادئ العقلية الأولية في تأسيس المعرفة.',
                    ],
                    'en' => [
                        'title' => 'Is empirical observation the sole source of reliable knowledge?',
                        'body' => 'Examining the scope of the scientific method and the role of foundational rational principles in grounding knowledge.',
                    ],
                ],
                'answer' => [
                    'categories' => ['rational-arguments'],
                    'translations' => [
                        'ar' => [
                            'short_answer' => 'لا؛ لأن المنهج التجريبي نفسه يعتمد على مسلّمات عقلية قبلية كقانون عدم التناقض والسببية لا يمكن إثباتها بالتجربة وحدها.',
                            'detailed_answer' => 'رغم أن المنهج التجريبي أداة عظيمة لدراسة الظواهر المادية المتكررة، إلا أن دعوى حصر المعرفة فيه دعوى تنقض نفسها لأنها ليست نتيجة تجربة مخبرية [Ref: نظرية المعرفة]. فالعلم التجريبي يستند إلى صدق الحواس، ومبدأ السببية، وقواعد الاستنباط المنطقي والرياضي.',
                        ],
                        'en' => [
                            'short_answer' => 'No; the scientific method presupposes rational axioms such as non-contradiction and uniformity of nature that cannot themselves be proven empirically.',
                            'detailed_answer' => 'Empirical inquiry excels at testing repeatable physical hypotheses, yet strict scientism refutes itself because the claim that only empirical statements are knowable is not itself empirically testable [Ref: Foundations of Epistemology]. Science depends on logic, mathematics, reliable testimony, and causal reasoning.',
                        ],
                    ],
                    'steps' => [
                        [
                            'order' => 1,
                            'type' => MethodologyType::Descriptive,
                            'translations' => [
                                'ar' => [
                                    'name' => 'توصيف حدود المنهج التجريبي',
                                    'description' => 'بيان مجال عمل التجربة الحسية وما يقع خارج نطاق القياس المادي.',
                                ],
                                'en' => [
                                    'name' => 'Describing Empirical Scope',
                                    'description' => 'Clarifying what observational testing measures and what lies outside its instrument range.',
                                ],
                            ],
                        ],
                        [
                            'order' => 2,
                            'type' => MethodologyType::Comparative,
                            'translations' => [
                                'ar' => [
                                    'name' => 'المقارنة بين التجربة والبديهيات العقلية',
                                    'description' => 'مقابلة المعارف البعدية المكتسبة بالملاحظة مع المبادئ القبلية الحاكمة للفكر.',
                                ],
                                'en' => [
                                    'name' => 'Comparing Empirical and A Priori Grounds',
                                    'description' => 'Contrasting observational findings with the logical axioms required to interpret them.',
                                ],
                            ],
                        ],
                        [
                            'order' => 3,
                            'type' => MethodologyType::Inductive,
                            'translations' => [
                                'ar' => [
                                    'name' => 'الاستقراء التاريخي للممارسة العلمية',
                                    'description' => 'رصد اعتماد النظريات العلمية عبر العصور على التفسير العقلي والرياضي.',
                                ],
                                'en' => [
                                    'name' => 'Inductive Review of Scientific Practice',
                                    'description' => 'Observing how major scientific frameworks consistently rely on rational and mathematical inference.',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'transmission-ar-only',
                'categories' => ['creed-and-faith'],
                'tags' => ['history'],
                'translations' => [
                    'ar' => [
                        'title' => 'ما معايير التوثيق التاريخي عند دراسة الروايات والأخبار التراثية؟',
                        'body' => 'سؤال باللغة العربية فقط يوضح آلية الرجوع التلقائي للغة الافتراضية عند غياب الترجمة الإنجليزية.',
                    ],
                ],
                'answer' => [
                    'categories' => ['textual-evidence'],
                    'translations' => [
                        'ar' => [
                            'short_answer' => 'يقوم التوثيق التاريخي على فحص اتصال السند، وعدالة وضبط النقلة، ومطابقة المتن للمصادر المحفوظة والأدلة القاطعة.',
                            'detailed_answer' => 'طور العلماء منهجاً نقدياً صارماً لتمحيص الأخبار التاريخية يوازن بين النقد الخارجي لسلامة السند والنقد الداخلي لمدلول النص وخلوه من الشذوذ والعلة القادحة [Ref: مقدمة ابن الصلاح]. ويظل هذا المنهج مرجعاً في التحقق من دقة النقل التاريخي.',
                        ],
                    ],
                    'steps' => [
                        [
                            'order' => 1,
                            'type' => MethodologyType::Historical,
                            'translations' => [
                                'ar' => [
                                    'name' => 'التحقيق التاريخي ونقد المصادر',
                                    'description' => 'تتبع سلاسل النقل والمقابلة بين المخطوطات والشواهد الزمنية.',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
