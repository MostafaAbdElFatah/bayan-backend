<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Models\Answer;
use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Tags\Models\Tag;
use App\Features\Users\Models\User;
use App\Shared\Enums\ContentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MassiveKnowledgeCatalogSeeder extends Seeder
{
    private const int CHUNK_SIZE = 80;

    /**
     * Seed 150 cohesive questions, ~260 dual-tier answers with `[Ref: ...]` citations,
     * ~650 methodology steps across all 7 MethodologyTypes, and ~350 related-question links.
     */
    public function run(): void
    {
        if (User::query()->count() < 20) {
            $this->call(RichCommunityUsersSeeder::class);
        }

        if (Category::query()->count() < 20) {
            $this->call(ExtendedTaxonomySeeder::class);
        }

        /** @var array<string, int> $languageIds */
        $languageIds = Language::query()
            ->whereIn('code', ['ar', 'en', 'fr', 'tr', 'ur', 'id'])
            ->pluck('id', 'code')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if (! isset($languageIds['ar'], $languageIds['en'])) {
            $this->call(LanguageSeeder::class);
            /** @var array<string, int> $languageIds */
            $languageIds = Language::query()
                ->whereIn('code', ['ar', 'en', 'fr', 'tr', 'ur', 'id'])
                ->pluck('id', 'code')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();
        }

        /** @var array<string, int> $usersByEmail */
        $usersByEmail = User::query()
            ->where('is_active', true)
            ->pluck('id', 'email')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        /** @var list<int> $contributorIds */
        $contributorIds = User::query()
            ->where('is_active', true)
            ->where('email', 'like', 'contributor.%@bayan.local')
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($contributorIds === []) {
            $contributorIds = array_values($usersByEmail);
        }

        /** @var array<string, int> $questionCategoryIds */
        $questionCategoryIds = Category::query()
            ->where('type', CategoryType::Question->value)
            ->pluck('id', 'slug')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        /** @var array<string, int> $answerCategoryIds */
        $answerCategoryIds = Category::query()
            ->where('type', CategoryType::Answer->value)
            ->pluck('id', 'slug')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        /** @var array<string, int> $tagIds */
        $tagIds = Tag::query()
            ->pluck('id', 'slug')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        DB::transaction(function () use (
            $languageIds,
            $usersByEmail,
            $contributorIds,
            $questionCategoryIds,
            $answerCategoryIds,
            $tagIds,
        ): void {
            $this->seedCatalog(
                $languageIds,
                $usersByEmail,
                $contributorIds,
                $questionCategoryIds,
                $answerCategoryIds,
                $tagIds,
            );
        });
    }

    /**
     * @param  array<string, int>  $languageIds
     * @param  array<string, int>  $usersByEmail
     * @param  list<int>  $contributorIds
     * @param  array<string, int>  $questionCategoryIds
     * @param  array<string, int>  $answerCategoryIds
     * @param  array<string, int>  $tagIds
     */
    private function seedCatalog(
        array $languageIds,
        array $usersByEmail,
        array $contributorIds,
        array $questionCategoryIds,
        array $answerCategoryIds,
        array $tagIds,
    ): void {
        $topics = ScholarlyKnowledgeBlueprint::topics();
        $angles = ScholarlyKnowledgeBlueprint::inquiryAngles();
        $methodologyTemplates = ScholarlyKnowledgeBlueprint::methodologyTemplates();
        $baseNow = CarbonImmutable::now();

        $defaultReviewerId = $usersByEmail['reviewer@bayan.local'] ?? $contributorIds[0];
        $translatorByCode = [
            'ar' => $usersByEmail['editor@bayan.local'] ?? $defaultReviewerId,
            'en' => $usersByEmail['translator.en@bayan.local'] ?? $defaultReviewerId,
            'fr' => $usersByEmail['translator.fr@bayan.local'] ?? $defaultReviewerId,
            'tr' => $usersByEmail['translator.tr@bayan.local'] ?? $defaultReviewerId,
            'ur' => $usersByEmail['translator.ur@bayan.local'] ?? $defaultReviewerId,
            'id' => $usersByEmail['translator.id@bayan.local'] ?? $defaultReviewerId,
        ];

        $entries = [];
        $index = 0;

        foreach ($topics as $topicIndex => $topic) {
            foreach ($angles as $angleIndex => $angle) {
                $arTitle = sprintf($angle['ar_title'], $topic['ar_subject']);
                $statusInfo = $this->resolveLifecycleStatus($index);

                $entries[] = [
                    'index' => $index,
                    'topic_index' => $topicIndex,
                    'angle_index' => $angleIndex,
                    'topic' => $topic,
                    'angle' => $angle,
                    'ar_title' => $arTitle,
                    'status' => $statusInfo['status'],
                    'is_deleted' => $statusInfo['is_deleted'],
                ];

                $index++;
            }
        }

        $arTitles = array_map(static fn (array $entry): string => $entry['ar_title'], $entries);

        /** @var array<string, int> $existingQuestionIdByArTitle */
        $existingQuestionIdByArTitle = DB::table('question_translations')
            ->where('language_id', $languageIds['ar'])
            ->whereIn('title', $arTitles)
            ->pluck('question_id', 'title')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $questionTranslationRows = [];
        $categorizableRows = [];
        $questionTagRows = [];
        $questionMorph = (new Question)->getMorphClass();
        $answerMorph = (new Answer)->getMorphClass();

        /** @var array<int, int> $questionIdsByEntryIndex */
        $questionIdsByEntryIndex = [];
        /** @var array<string, list<int>> $approvedQuestionIdsByPillar */
        $approvedQuestionIdsByPillar = [];
        /** @var array<int, list<int>> $approvedQuestionIdsByTopic */
        $approvedQuestionIdsByTopic = [];

        foreach ($entries as $entry) {
            $idx = $entry['index'];
            $topic = $entry['topic'];
            $angle = $entry['angle'];
            $status = $entry['status'];
            $isDeleted = $entry['is_deleted'];

            $createdAt = $baseNow->subDays(175 - intdiv($idx * 170, 150))->subHours($idx % 19);
            $isReviewed = $status !== ContentStatus::Pending;
            $reviewedAt = $isReviewed ? $createdAt->addHours(6 + ($idx % 18)) : null;
            $deletedAt = $isDeleted ? $createdAt->addDays(3) : null;

            $authorId = $contributorIds[$idx % count($contributorIds)];
            $reviewerId = $isReviewed
                ? ($usersByEmail[$topic['scholar_email']] ?? $defaultReviewerId)
                : null;

            $arTitle = $entry['ar_title'];

            if (isset($existingQuestionIdByArTitle[$arTitle])) {
                $questionId = $existingQuestionIdByArTitle[$arTitle];
                DB::table('questions')
                    ->where('id', $questionId)
                    ->update([
                        'status' => $status->value,
                        'reviewed_by' => $reviewerId,
                        'reviewed_at' => $reviewedAt,
                        'deleted_at' => $deletedAt,
                        'updated_at' => $reviewedAt ?? $createdAt,
                    ]);
            } else {
                $questionId = (int) DB::table('questions')->insertGetId([
                    'user_id' => $authorId,
                    'status' => $status->value,
                    'reviewed_by' => $reviewerId,
                    'reviewed_at' => $reviewedAt,
                    'deleted_at' => $deletedAt,
                    'created_at' => $createdAt,
                    'updated_at' => $reviewedAt ?? $createdAt,
                ]);
                $existingQuestionIdByArTitle[$arTitle] = $questionId;
            }

            $questionIdsByEntryIndex[$idx] = $questionId;

            if ($status === ContentStatus::Approved && ! $isDeleted) {
                $approvedQuestionIdsByPillar[$topic['pillar']][] = $questionId;
                $approvedQuestionIdsByTopic[$entry['topic_index']][] = $questionId;
            }

            $localesForEntry = $this->resolveLocalesForEntry($entry['topic_index'], $entry['angle_index'], $status);

            foreach ($localesForEntry as $code) {
                if (! isset($languageIds[$code])) {
                    continue;
                }

                $localizedSubject = $topic["{$code}_subject"];
                $title = sprintf($angle["{$code}_title"], $localizedSubject);
                $body = sprintf($angle["{$code}_body"], $localizedSubject);

                $translationStatus = $status;
                if ($status === ContentStatus::Approved && $code === 'id' && $idx % 9 === 0) {
                    $translationStatus = ContentStatus::Pending;
                }

                $transReviewed = $translationStatus !== ContentStatus::Pending;

                $questionTranslationRows[] = [
                    'question_id' => $questionId,
                    'language_id' => $languageIds[$code],
                    'title' => $title,
                    'body' => $body,
                    'status' => $translationStatus->value,
                    'translated_by' => $code === 'ar' ? $authorId : $translatorByCode[$code],
                    'reviewed_by' => $transReviewed ? ($reviewerId ?? $defaultReviewerId) : null,
                    'reviewed_at' => $transReviewed ? ($reviewedAt ?? $createdAt->addHours(8)) : null,
                    'created_at' => $createdAt,
                    'updated_at' => $reviewedAt ?? $createdAt,
                ];
            }

            foreach ($topic['question_categories'] as $catSlug) {
                if (isset($questionCategoryIds[$catSlug])) {
                    $categorizableRows[] = [
                        'category_id' => $questionCategoryIds[$catSlug],
                        'categorizable_type' => $questionMorph,
                        'categorizable_id' => $questionId,
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ];
                }
            }

            foreach ($topic['tags'] as $tagIndex => $tagSlug) {
                if ($tagIndex === 3 && $entry['angle_index'] % 2 === 1) {
                    continue;
                }

                if (isset($tagIds[$tagSlug])) {
                    $questionTagRows[] = [
                        'question_id' => $questionId,
                        'tag_id' => $tagIds[$tagSlug],
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ];
                }
            }
        }

        $this->chunkedUpsert(
            'question_translations',
            $questionTranslationRows,
            ['question_id', 'language_id'],
            ['title', 'body', 'status', 'translated_by', 'reviewed_by', 'reviewed_at', 'updated_at'],
        );

        $this->chunkedInsertOrIgnore('question_tags', $questionTagRows);

        // === SEED DUAL-TIER ANSWERS & METHODOLOGY STEPS ===
        $allQuestionIds = array_values($questionIdsByEntryIndex);
        $existingAnswers = DB::table('answers')
            ->whereIn('question_id', $allQuestionIds)
            ->get(['id', 'question_id', 'user_id']);

        /** @var array<string, int> $answerIdByPair */
        $answerIdByPair = [];
        foreach ($existingAnswers as $existingAnswer) {
            $answerIdByPair["{$existingAnswer->question_id}:{$existingAnswer->user_id}"] = (int) $existingAnswer->id;
        }

        $answerTranslationRows = [];
        /** @var list<array{answer_id: int, step_order: int, methodology_type: int, locales: list<string>, topic: array<string, mixed>, translator_map: array<string, int>, reviewer_id: int, timestamp: CarbonImmutable}> $stepPlans */
        $stepPlans = [];

        foreach ($entries as $entry) {
            $idx = $entry['index'];
            $status = $entry['status'];
            $isDeleted = $entry['is_deleted'];

            if ($status === ContentStatus::Rejected || $isDeleted) {
                continue;
            }

            $questionId = $questionIdsByEntryIndex[$idx];
            $topic = $entry['topic'];
            $angle = $entry['angle'];
            $createdAt = $baseNow->subDays(175 - intdiv($idx * 170, 150))->addHours(4);

            $primaryScholarId = $usersByEmail[$topic['scholar_email']] ?? $defaultReviewerId;
            $secondaryScholarId = $usersByEmail[$topic['secondary_scholar_email']] ?? $contributorIds[0];
            $tertiaryScholarId = $usersByEmail['editor@bayan.local'] ?? $contributorIds[1 % count($contributorIds)];

            $desiredAnswers = $status === ContentStatus::Pending
                ? 1
                : ($idx % 10 === 0 ? 3 : $angle['answer_count']);

            $answerCandidates = [
                [
                    'author_id' => $primaryScholarId,
                    'categories' => $topic['answer_categories'],
                    'tier' => 'primary',
                    'status' => $status,
                ],
                [
                    'author_id' => $secondaryScholarId !== $primaryScholarId ? $secondaryScholarId : $tertiaryScholarId,
                    'categories' => $topic['secondary_answer_categories'],
                    'tier' => 'secondary',
                    'status' => $idx % 14 === 0 ? ContentStatus::Pending : ContentStatus::Approved,
                ],
                [
                    'author_id' => $contributorIds[($idx + 5) % count($contributorIds)],
                    'categories' => ['comparative-and-historical-synthesis'],
                    'tier' => 'supplementary',
                    'status' => ContentStatus::Approved,
                ],
            ];

            $localesForEntry = $this->resolveLocalesForEntry($entry['topic_index'], $entry['angle_index'], $status);
            $answerLocales = array_values(array_intersect($localesForEntry, ['ar', 'en', 'fr', 'tr']));

            for ($a = 0; $a < $desiredAnswers; $a++) {
                $candidate = $answerCandidates[$a];
                $ansAuthorId = $candidate['author_id'];
                $ansStatus = $candidate['status'];
                $ansReviewed = $ansStatus !== ContentStatus::Pending;
                $ansCreatedAt = $createdAt->addHours($a * 5);
                $ansReviewedAt = $ansReviewed ? $ansCreatedAt->addHours(3) : null;

                $pairKey = "{$questionId}:{$ansAuthorId}";

                if (isset($answerIdByPair[$pairKey])) {
                    $answerId = $answerIdByPair[$pairKey];
                } else {
                    $answerId = (int) DB::table('answers')->insertGetId([
                        'question_id' => $questionId,
                        'user_id' => $ansAuthorId,
                        'status' => $ansStatus->value,
                        'reviewed_by' => $ansReviewed ? $defaultReviewerId : null,
                        'reviewed_at' => $ansReviewedAt,
                        'deleted_at' => null,
                        'created_at' => $ansCreatedAt,
                        'updated_at' => $ansReviewedAt ?? $ansCreatedAt,
                    ]);
                    $answerIdByPair[$pairKey] = $answerId;
                }

                foreach ($candidate['categories'] as $ansCatSlug) {
                    if (isset($answerCategoryIds[$ansCatSlug])) {
                        $categorizableRows[] = [
                            'category_id' => $answerCategoryIds[$ansCatSlug],
                            'categorizable_type' => $answerMorph,
                            'categorizable_id' => $answerId,
                            'created_at' => $ansCreatedAt,
                            'updated_at' => $ansCreatedAt,
                        ];
                    }
                }

                foreach ($answerLocales as $code) {
                    if (! isset($languageIds[$code])) {
                        continue;
                    }

                    $content = $this->composeAnswerText($code, $topic, $angle, $candidate['tier']);

                    $answerTranslationRows[] = [
                        'answer_id' => $answerId,
                        'language_id' => $languageIds[$code],
                        'short_answer' => $content['short'],
                        'detailed_answer' => $content['detailed'],
                        'status' => $ansStatus->value,
                        'translated_by' => $code === 'ar' ? $ansAuthorId : $translatorByCode[$code],
                        'reviewed_by' => $ansReviewed ? $defaultReviewerId : null,
                        'reviewed_at' => $ansReviewedAt,
                        'created_at' => $ansCreatedAt,
                        'updated_at' => $ansReviewedAt ?? $ansCreatedAt,
                    ];
                }

                $stepTypes = $a === 0
                    ? $topic['methodologies']
                    : [
                        MethodologyType::cases()[($idx + $a) % count(MethodologyType::cases())],
                        MethodologyType::cases()[($idx + $a + 3) % count(MethodologyType::cases())],
                    ];

                $order = 1;
                $seenTypes = [];
                foreach ($stepTypes as $stepType) {
                    if (in_array($stepType->value, $seenTypes, true)) {
                        continue;
                    }
                    $seenTypes[] = $stepType->value;

                    $stepPlans[] = [
                        'answer_id' => $answerId,
                        'step_order' => $order,
                        'methodology_type' => $stepType->value,
                        'locales' => $answerLocales,
                        'topic' => $topic,
                        'translator_map' => $translatorByCode,
                        'reviewer_id' => $defaultReviewerId,
                        'timestamp' => $ansCreatedAt,
                    ];
                    $order++;
                }
            }
        }

        $this->chunkedInsertOrIgnore('categorizables', $categorizableRows);

        $this->chunkedUpsert(
            'answer_translations',
            $answerTranslationRows,
            ['answer_id', 'language_id'],
            ['short_answer', 'detailed_answer', 'status', 'translated_by', 'reviewed_by', 'reviewed_at', 'updated_at'],
        );

        // Upsert methodology steps
        $stepRows = array_map(
            static fn (array $plan): array => [
                'answer_id' => $plan['answer_id'],
                'step_order' => $plan['step_order'],
                'methodology_type' => $plan['methodology_type'],
                'created_at' => $plan['timestamp'],
                'updated_at' => $plan['timestamp'],
            ],
            $stepPlans,
        );

        $this->chunkedUpsert(
            'response_methodology_steps',
            $stepRows,
            ['answer_id', 'step_order'],
            ['methodology_type', 'updated_at'],
        );

        $seededAnswerIds = array_values(array_unique(array_map(
            static fn (array $plan): int => $plan['answer_id'],
            $stepPlans,
        )));

        /** @var array<string, int> $stepIdByKey */
        $stepIdByKey = [];
        foreach (array_chunk($seededAnswerIds, 200) as $ansChunk) {
            $fetchedSteps = DB::table('response_methodology_steps')
                ->whereIn('answer_id', $ansChunk)
                ->get(['id', 'answer_id', 'step_order']);

            foreach ($fetchedSteps as $fetchedStep) {
                $stepIdByKey["{$fetchedStep->answer_id}:{$fetchedStep->step_order}"] = (int) $fetchedStep->id;
            }
        }

        $stepTranslationRows = [];

        foreach ($stepPlans as $plan) {
            $stepKey = "{$plan['answer_id']}:{$plan['step_order']}";
            $stepId = $stepIdByKey[$stepKey] ?? null;

            if ($stepId === null) {
                continue;
            }

            $typeTemplates = $methodologyTemplates[$plan['methodology_type']] ?? $methodologyTemplates[MethodologyType::Analytical->value];

            foreach ($plan['locales'] as $code) {
                if (! isset($languageIds[$code], $typeTemplates[$code])) {
                    continue;
                }

                $localizedSubject = (string) $plan['topic']["{$code}_subject"];

                $stepTranslationRows[] = [
                    'step_id' => $stepId,
                    'language_id' => $languageIds[$code],
                    'name' => $typeTemplates[$code]['name'],
                    'description' => sprintf($typeTemplates[$code]['description'], $localizedSubject),
                    'status' => ContentStatus::Approved->value,
                    'translated_by' => $plan['translator_map'][$code],
                    'reviewed_by' => $plan['reviewer_id'],
                    'reviewed_at' => $plan['timestamp'],
                    'created_at' => $plan['timestamp'],
                    'updated_at' => $plan['timestamp'],
                ];
            }
        }

        $this->chunkedUpsert(
            'response_methodology_step_translations',
            $stepTranslationRows,
            ['step_id', 'language_id'],
            ['name', 'description', 'status', 'translated_by', 'reviewed_by', 'reviewed_at', 'updated_at'],
        );

        // === WEAVE CANONICAL RELATED QUESTIONS GRAPH (CHECK: question_id < related_question_id) ===
        $this->seedRelatedQuestionsGraph($approvedQuestionIdsByTopic, $approvedQuestionIdsByPillar, $baseNow);
    }

    /**
     * @param  array<int, list<int>>  $byTopic
     * @param  array<string, list<int>>  $byPillar
     */
    private function seedRelatedQuestionsGraph(
        array $byTopic,
        array $byPillar,
        CarbonImmutable $now,
    ): void {
        /** @var array<string, array{question_id: int, related_question_id: int, created_at: CarbonImmutable, updated_at: CarbonImmutable}> $pairs */
        $pairs = [];

        $registerPair = static function (int $left, int $right) use (&$pairs, $now): void {
            if ($left === $right) {
                return;
            }

            $first = min($left, $right);
            $second = max($left, $right);
            $pairs["{$first}:{$second}"] = [
                'question_id' => $first,
                'related_question_id' => $second,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        };

        // Connect inquiry angles within each of the 30 topics
        foreach ($byTopic as $topicIds) {
            $count = count($topicIds);
            for ($i = 0; $i < $count; $i++) {
                for ($j = $i + 1; $j < $count; $j++) {
                    $registerPair($topicIds[$i], $topicIds[$j]);
                }
            }
        }

        // Connect cross-topic bridges inside each intellectual pillar
        foreach ($byPillar as $pillarIds) {
            $count = count($pillarIds);
            for ($i = 0; $i < $count - 2; $i++) {
                $registerPair($pillarIds[$i], $pillarIds[$i + 2]);
            }
        }

        $this->chunkedInsertOrIgnore('related_questions', array_values($pairs));
    }

    /**
     * Determine realistic lifecycle distribution across 150 questions:
     * - 130 Approved (spanning ~9 full pagination pages of 15 items)
     * - 14 Pending (awaiting moderation queue)
     * - 4 Rejected (editorial audit history)
     * - 2 Soft-Deleted
     *
     * @return array{status: ContentStatus, is_deleted: bool}
     */
    private function resolveLifecycleStatus(int $index): array
    {
        if ($index === 148 || $index === 149) {
            return ['status' => ContentStatus::Pending, 'is_deleted' => true];
        }

        if (in_array($index, [144, 145, 146, 147], true)) {
            return ['status' => ContentStatus::Rejected, 'is_deleted' => false];
        }

        if ($index >= 130) {
            return ['status' => ContentStatus::Pending, 'is_deleted' => false];
        }

        return ['status' => ContentStatus::Approved, 'is_deleted' => false];
    }

    /**
     * Choose translation locales per entry, intentionally keeping ~22 approved questions
     * Arabic-only so Q3 Fallback Translation Banner can be verified naturally in the UI.
     *
     * @return list<'ar'|'en'|'fr'|'tr'|'ur'|'id'>
     */
    private function resolveLocalesForEntry(int $topicIndex, int $angleIndex, ContentStatus $status): array
    {
        if ($status !== ContentStatus::Approved) {
            return $topicIndex % 2 === 0 ? ['ar', 'en'] : ['ar'];
        }

        // Angle 3 ('arabic-fallback') stays Arabic-only for 22 topics to showcase Q3 fallback!
        if ($angleIndex === 3 && $topicIndex < 22) {
            return ['ar'];
        }

        // Angle 0 ('foundations') carries full 6-locale global translations!
        if ($angleIndex === 0) {
            return ['ar', 'en', 'fr', 'tr', 'ur', 'id'];
        }

        // Comparative entries carry 5 locales across topics
        if ($angleIndex === 2) {
            return ['ar', 'en', 'fr', 'tr', 'ur'];
        }

        return ['ar', 'en'];
    }

    /**
     * Compose dual-tier short & detailed answers with parsable `[Ref: ...]` citation anchors.
     *
     * @param  array<string, mixed>  $topic
     * @param  array<string, mixed>  $angle
     * @return array{short: string, detailed: string}
     */
    private function composeAnswerText(string $code, array $topic, array $angle, string $tier): array
    {
        if ($code === 'ar') {
            $short = match ($tier) {
                'secondary' => "بالتحليل المقارن {$angle['ar_angle_focus']}، يتقرر أن {$topic['ar_evidence']}، وهو ما يعضد الأصل البرهاني للمسألة ويدفع اللبس المنهجي.",
                'supplementary' => "من الوجهة التكميلية التطبيقية، فإن تحرير ({$topic['ar_subject']}) يستلزم الجمع بين القطعيات العقلية والتوثيق المصدري المنضبط.",
                default => "{$topic['ar_thesis']}؛ وذلك بالنظر إلى القضية {$angle['ar_angle_focus']}.",
            };

            $detailed = match ($tier) {
                'secondary' => "يتناول هذا الجواب المسألة {$angle['ar_angle_focus']} عبر مسار تكميلي يركز على كشف اللوازم المعرفية:\n\n"
                    ."أولاً: إن {$topic['ar_evidence']}، مما يبطل الفرضيات الاختزالية التي تتجاهل شروط الإمكان العقلي [Ref: {$topic['ar_ref_secondary']}].\n\n"
                    ."ثانياً: عند مطابقة هذا الأصل مع الشواهد التفصيلية في مبحث ({$topic['ar_subject']}) يتبين اتساق البناء البرهاني وتكامل دلالاته مع المصادر التأسيسية [Ref: {$topic['ar_ref_primary']}].",
                'supplementary' => "إضافةً إلى التأصيل السابق حول ({$topic['ar_subject']})، يجدر التنبيه إلى أن ضبط المصطلحات قبل المحاكمة النقدية يختصر كثيراً من الخلاف اللفظي؛ إذ إن {$topic['ar_thesis']} كما قرره المحققون في مصنفاتهم المعتمدة [Ref: {$topic['ar_ref_primary']}] وبما يتوافق مع النقد المنهجي المعاصر [Ref: {$topic['en_ref_primary']}].",
                default => "تتأسس معالجة ({$topic['ar_subject']}) {$angle['ar_angle_focus']} على ركيزتين متلازمتين:\n\n"
                    ."الركيزة الأولى (التأصيل البرهاني): أن {$topic['ar_thesis']}، وهو أصل مطّرد لا يتخلف في الميزان العقلي الصريح [Ref: {$topic['ar_ref_primary']}].\n\n"
                    ."الركيزة الثانية (الدليل التطبيقي ودفع الإشكال): أن {$topic['ar_evidence']}؛ وبذلك تندفع الشبهات الناشئة عن التعميم المتسرع أو الخلط بين المجالات المعرفية [Ref: {$topic['ar_ref_secondary']}].",
            };

            return ['short' => $short, 'detailed' => $detailed];
        }

        if ($code === 'fr') {
            return [
                'short' => "Selon une analyse rigoureuse portant sur {$topic['fr_subject']}, la démonstration établit la cohérence rationnelle et documentaire de cette thèse.",
                'detailed' => "L’examen méthodologique de {$topic['fr_subject']} repose sur deux axes complémentaires : la solidité des prémisses logiques [Ref: {$topic['en_ref_primary']}] et la vérification critique des sources primaires permettant d’écarter les réductionnismes contemporains [Ref: {$topic['en_ref_secondary']}].",
            ];
        }

        if ($code === 'tr') {
            return [
                'short' => "«{$topic['tr_subject']}» meselesinin burhânî tahlili, aklî zorunluluk ile sahih kaynak verilerinin tam bir uyum içinde olduğunu ortaya koymaktadır.",
                'detailed' => "Bu meselede metodolojik inceleme iki temel üzerine kuruludur: Birincisi, kavramların netleştirilmesi ve iç çelişkiden uzak aklî استدلال [Ref: {$topic['en_ref_primary']}]; ikincisi ise indirgemeci iddiaları geçersiz kılan mukayeseli kaynak tahkikidir [Ref: {$topic['en_ref_secondary']}].",
            ];
        }

        $shortEn = match ($tier) {
            'secondary' => "{$angle['en_angle_focus']}, {$topic['en_evidence']}, reinforcing the primary demonstrative proof against reductionist objections.",
            'supplementary' => "As a supplementary synthesis on {$topic['en_subject']}, rigorous term disambiguation unites classical proof with contemporary analytical standards.",
            default => "{$topic['en_thesis']}—evaluated {$angle['en_angle_focus']}.",
        };

        $detailedEn = match ($tier) {
            'secondary' => "Approaching {$topic['en_subject']} ("
                .lcfirst((string) $angle['en_angle_focus'])
                .") highlights two decisive epistemic safeguards:\n\n"
                ."1. Structural Entailment: {$topic['en_evidence']}, neutralizing circular skeptical counterclaims [Ref: {$topic['en_ref_secondary']}].\n\n"
                ."2. Cross-Tradition Corroboration: Classical verification canons converge directly with modern analytical rigor on this point [Ref: {$topic['en_ref_primary']}].",
            'supplementary' => "Complementing the primary exposition of {$topic['en_subject']}, careful demarcation between empirical description and metaphysical inference prevents category errors. {$topic['en_thesis']} [Ref: {$topic['en_ref_primary']}], as further substantiated in comparative scholarship [Ref: {$topic['en_ref_secondary']}].",
            default => "A rigorous examination of {$topic['en_subject']} proceeds across two interlocking pillars:\n\n"
                ."First (Foundational Grounding): {$topic['en_thesis']}, establishing an internally coherent explanatory baseline [Ref: {$topic['en_ref_primary']}].\n\n"
                ."Second (Evidentiary & Critical Closure): {$topic['en_evidence']}, thereby resolving objections rooted in category conflation or selective evidence [Ref: {$topic['en_ref_secondary']}].",
        };

        return ['short' => $shortEn, 'detailed' => $detailedEn];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  non-empty-list<non-empty-string>  $uniqueBy
     * @param  list<string>  $update
     */
    private function chunkedUpsert(string $table, array $rows, array $uniqueBy, array $update): void
    {
        if ($rows === []) {
            return;
        }

        foreach (array_chunk($rows, self::CHUNK_SIZE) as $chunk) {
            DB::table($table)->upsert($chunk, $uniqueBy, $update);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function chunkedInsertOrIgnore(string $table, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        foreach (array_chunk($rows, self::CHUNK_SIZE) as $chunk) {
            DB::table($table)->insertOrIgnore($chunk);
        }
    }
}
