<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Notifications\SubmissionQueuedForReviewNotification;
use App\Features\Versioning\Notifications\SubmissionReviewedNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EngagementAndModerationSeeder extends Seeder
{
    private const int CHUNK_SIZE = 80;

    /**
     * Seed ~450 scholarly discussion comments, ~950 polymorphic immutable versions
     * (including derived v2/v3 revision chains), ~280 editorial version comments,
     * and ~180 database notifications across moderation and contributor accounts.
     */
    public function run(): void
    {
        if (Question::query()->count() < 50) {
            $this->call(MassiveKnowledgeCatalogSeeder::class);
        }

        DB::transaction(function (): void {
            $this->seedDiscussionComments();
            $versionSummary = $this->seedVersionsAndEditorialComments();
            $this->seedModerationNotifications($versionSummary);
        });
    }

    /**
     * Seed ~450 chronological multilingual discussion comments (including ~25 soft-deleted moderated samples).
     */
    private function seedDiscussionComments(): void
    {
        $approvedQuestions = Question::query()
            ->where('status', ContentStatus::Approved->value)
            ->orderBy('id')
            ->get(['id', 'reviewed_at', 'created_at']);

        if ($approvedQuestions->isEmpty()) {
            return;
        }

        /** @var list<int> $commenterIds */
        $commenterIds = User::query()
            ->where('is_active', true)
            ->where('email', 'like', '%@bayan.local')
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($commenterIds === []) {
            return;
        }

        $existingSignatures = [];
        $duplicateIds = [];
        $existingComments = DB::table('comments')->orderBy('id')->get(['id', 'question_id', 'body']);
        foreach ($existingComments as $existing) {
            $sig = "{$existing->question_id}:".md5((string) $existing->body);
            if (isset($existingSignatures[$sig])) {
                $duplicateIds[] = (int) $existing->id;

                continue;
            }
            $existingSignatures[$sig] = true;
        }

        if ($duplicateIds !== []) {
            foreach (array_chunk($duplicateIds, self::CHUNK_SIZE) as $idChunk) {
                DB::table('comments')->whereIn('id', $idChunk)->delete();
            }
        }

        $templates = $this->commentTemplates();
        $rowsToInsert = [];
        $commentCounter = 0;

        foreach ($approvedQuestions as $qIdx => $question) {
            $commentsForQuestion = ($qIdx % 4) + 2; // 2 to 5 comments per question (~455 total across 130+ questions)
            $anchorTime = CarbonImmutable::parse($question->reviewed_at ?? $question->created_at ?? now());

            for ($slot = 0; $slot < $commentsForQuestion; $slot++) {
                $template = $templates[($qIdx * 3 + $slot) % count($templates)];
                $authorId = $commenterIds[($qIdx * 5 + $slot * 7) % count($commenterIds)];
                $body = sprintf($template['body'], $question->id);
                $signature = "{$question->id}:".md5($body);

                if (isset($existingSignatures[$signature])) {
                    $commentCounter++;

                    continue;
                }

                $createdAt = $anchorTime->addHours(4 + ($slot * 9));
                $isModeratedSoftDelete = ($commentCounter % 18 === 17);

                $rowsToInsert[] = [
                    'question_id' => $question->id,
                    'user_id' => $authorId,
                    'language_code' => $template['lang'],
                    'body' => $body,
                    'deleted_at' => $isModeratedSoftDelete ? $createdAt->addHours(2) : null,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ];

                $existingSignatures[$signature] = true;
                $commentCounter++;
            }
        }

        $this->chunkedInsert('comments', $rowsToInsert);
    }

    /**
     * Seed ~950 immutable Version snapshots (v1 baselines + v2/v3 derived revision proposals)
     * and ~280 VersionComment editorial notes.
     *
     * @return list<array{
     *     version_id: int,
     *     versionable_type: string,
     *     versionable_id: int,
     *     version_number: int,
     *     status: VersionStatus,
     *     submitted_by: int,
     *     reviewed_by: int|null,
     *     summary: string,
     *     comment_type: VersionCommentType,
     *     comment_body: string|null,
     *     created_at: CarbonImmutable
     * }>
     */
    private function seedVersionsAndEditorialComments(): array
    {
        /** @var list<int> $reviewerIds */
        $reviewerIds = User::query()
            ->role([RoleName::Reviewer->value, RoleName::Admin->value, RoleName::SuperAdmin->value])
            ->where('is_active', true)
            ->where('email', 'like', '%@bayan.local')
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        /** @var list<int> $translatorIds */
        $translatorIds = User::query()
            ->role(RoleName::Translator->value)
            ->where('is_active', true)
            ->where('email', 'like', '%@bayan.local')
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        /** @var list<int> $contributorIds */
        $contributorIds = User::query()
            ->where('is_active', true)
            ->where('email', 'like', '%@bayan.local')
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($reviewerIds === []) {
            $reviewerIds = $contributorIds;
        }

        if ($translatorIds === []) {
            $translatorIds = $reviewerIds;
        }

        $questionMorph = (new Question)->getMorphClass();
        $questionTransMorph = (new QuestionTranslation)->getMorphClass();
        $answerMorph = (new Answer)->getMorphClass();
        $answerTransMorph = (new AnswerTranslation)->getMorphClass();
        $categoryTransMorph = (new CategoryTranslation)->getMorphClass();
        $tagTransMorph = (new TagTranslation)->getMorphClass();

        // Preload category & tag links for question snapshots
        $qCategories = [];
        foreach (DB::table('categorizables')->where('categorizable_type', $questionMorph)->get(['categorizable_id', 'category_id']) as $row) {
            $qCategories[(int) $row->categorizable_id][] = (int) $row->category_id;
        }

        $qTags = [];
        foreach (DB::table('question_tags')->get(['question_id', 'tag_id']) as $row) {
            $qTags[(int) $row->question_id][] = (int) $row->tag_id;
        }

        $v1Rows = [];

        // 1. Question v1 snapshots (all ~153 questions)
        $questions = Question::withTrashed()->orderBy('id')->get();
        foreach ($questions as $question) {
            $createdAt = CarbonImmutable::parse($question->created_at ?? now());
            $v1Rows[] = [
                'versionable_type' => $questionMorph,
                'versionable_id' => $question->id,
                'version_number' => 1,
                'base_version_id' => null,
                'snapshot' => $this->encodeJson([
                    'category_ids' => $qCategories[$question->id] ?? [],
                    'tag_ids' => $qTags[$question->id] ?? [],
                ]),
                'status' => $question->status->value,
                'submitted_by' => $question->user_id,
                'reviewed_by' => $question->reviewed_by,
                'reviewed_at' => $question->reviewed_at,
                'created_at' => $createdAt,
            ];
        }

        // 2. QuestionTranslation v1 snapshots (up to 320 translations)
        $qTranslations = QuestionTranslation::query()->orderBy('id')->limit(320)->get();
        foreach ($qTranslations as $qt) {
            $createdAt = CarbonImmutable::parse($qt->created_at ?? now());
            $v1Rows[] = [
                'versionable_type' => $questionTransMorph,
                'versionable_id' => $qt->id,
                'version_number' => 1,
                'base_version_id' => null,
                'snapshot' => $this->encodeJson([
                    'language_id' => $qt->language_id,
                    'title' => $qt->title,
                    'body' => $qt->body,
                ]),
                'status' => $qt->status->value,
                'submitted_by' => $qt->translated_by,
                'reviewed_by' => $qt->reviewed_by,
                'reviewed_at' => $qt->reviewed_at,
                'created_at' => $createdAt,
            ];
        }

        // 3. Answer v1 snapshots (up to 150 answers)
        $answers = Answer::query()->orderBy('id')->limit(150)->get();
        foreach ($answers as $answer) {
            $createdAt = CarbonImmutable::parse($answer->created_at ?? now());
            $v1Rows[] = [
                'versionable_type' => $answerMorph,
                'versionable_id' => $answer->id,
                'version_number' => 1,
                'base_version_id' => null,
                'snapshot' => $this->encodeJson([
                    'question_id' => $answer->question_id,
                    'status' => $answer->status->value,
                ]),
                'status' => $answer->status->value,
                'submitted_by' => $answer->user_id,
                'reviewed_by' => $answer->reviewed_by,
                'reviewed_at' => $answer->reviewed_at,
                'created_at' => $createdAt,
            ];
        }

        // 4. AnswerTranslation v1 snapshots (up to 160 answer translations)
        $aTranslations = AnswerTranslation::query()->orderBy('id')->limit(160)->get();
        foreach ($aTranslations as $at) {
            $createdAt = CarbonImmutable::parse($at->created_at ?? now());
            $v1Rows[] = [
                'versionable_type' => $answerTransMorph,
                'versionable_id' => $at->id,
                'version_number' => 1,
                'base_version_id' => null,
                'snapshot' => $this->encodeJson([
                    'language_id' => $at->language_id,
                    'short_answer' => $at->short_answer,
                    'detailed_answer' => $at->detailed_answer,
                ]),
                'status' => $at->status->value,
                'submitted_by' => $at->translated_by,
                'reviewed_by' => $at->reviewed_by,
                'reviewed_at' => $at->reviewed_at,
                'created_at' => $createdAt,
            ];
        }

        // 5. Taxonomy translation v1 snapshots (40 category_translations + 40 tag_translations)
        foreach (CategoryTranslation::query()->orderBy('id')->limit(40)->get() as $ct) {
            $v1Rows[] = [
                'versionable_type' => $categoryTransMorph,
                'versionable_id' => $ct->id,
                'version_number' => 1,
                'base_version_id' => null,
                'snapshot' => $this->encodeJson([
                    'language_id' => $ct->language_id,
                    'name' => $ct->name,
                    'description' => $ct->description,
                ]),
                'status' => $ct->status->value,
                'submitted_by' => $ct->translated_by,
                'reviewed_by' => $ct->reviewed_by,
                'reviewed_at' => $ct->reviewed_at,
                'created_at' => CarbonImmutable::parse($ct->created_at ?? now()),
            ];
        }

        foreach (TagTranslation::query()->orderBy('id')->limit(40)->get() as $tt) {
            $v1Rows[] = [
                'versionable_type' => $tagTransMorph,
                'versionable_id' => $tt->id,
                'version_number' => 1,
                'base_version_id' => null,
                'snapshot' => $this->encodeJson([
                    'language_id' => $tt->language_id,
                    'name' => $tt->name,
                ]),
                'status' => $tt->status->value,
                'submitted_by' => $tt->translated_by,
                'reviewed_by' => $tt->reviewed_by,
                'reviewed_at' => $tt->reviewed_at,
                'created_at' => CarbonImmutable::parse($tt->created_at ?? now()),
            ];
        }

        $this->chunkedUpsert(
            'versions',
            $v1Rows,
            ['versionable_type', 'versionable_id', 'version_number'],
            ['snapshot', 'status', 'submitted_by', 'reviewed_by', 'reviewed_at'],
        );

        // Fetch v1 IDs to build derived v2 and v3 revision chains linked via base_version_id
        /** @var array<string, int> $v1IdMap */
        $v1IdMap = [];
        foreach (DB::table('versions')->where('version_number', 1)->get(['id', 'versionable_type', 'versionable_id']) as $v1) {
            $v1IdMap["{$v1->versionable_type}:{$v1->versionable_id}"] = (int) $v1->id;
        }

        $v2Rows = [];

        // Derived v2 proposals on 60 QuestionTranslations (25 pending, 20 approved, 15 rejected)
        foreach ($qTranslations->take(60)->values() as $idx => $qt) {
            $baseId = $v1IdMap["{$questionTransMorph}:{$qt->id}"] ?? null;
            if ($baseId === null) {
                continue;
            }

            $v2Status = match (true) {
                $idx < 25 => VersionStatus::Pending,
                $idx < 45 => VersionStatus::Approved,
                default => VersionStatus::Rejected,
            };

            $createdAt = CarbonImmutable::now()->subDays(30 - intdiv($idx, 2))->subHours($idx % 12);
            $isReviewed = $v2Status !== VersionStatus::Pending;
            $reviewerId = $isReviewed ? $reviewerIds[$idx % count($reviewerIds)] : null;

            $v2Rows[] = [
                'versionable_type' => $questionTransMorph,
                'versionable_id' => $qt->id,
                'version_number' => 2,
                'base_version_id' => $baseId,
                'snapshot' => $this->encodeJson([
                    'language_id' => $qt->language_id,
                    'title' => $qt->title,
                    'body' => $qt->body.' (صياغة تنقيحية مقترحة تزيد تحرير محل النزاع وضبط المصطلح).',
                ]),
                'status' => $v2Status->value,
                'submitted_by' => $translatorIds[$idx % count($translatorIds)],
                'reviewed_by' => $reviewerId,
                'reviewed_at' => $isReviewed ? $createdAt->addHours(5) : null,
                'created_at' => $createdAt,
            ];
        }

        // Derived v2 proposals on 60 AnswerTranslations (25 pending, 20 approved, 15 rejected)
        foreach ($aTranslations->take(60)->values() as $idx => $at) {
            $baseId = $v1IdMap["{$answerTransMorph}:{$at->id}"] ?? null;
            if ($baseId === null) {
                continue;
            }

            $v2Status = match (true) {
                $idx < 25 => VersionStatus::Pending,
                $idx < 45 => VersionStatus::Approved,
                default => VersionStatus::Rejected,
            };

            $createdAt = CarbonImmutable::now()->subDays(28 - intdiv($idx, 3))->subHours($idx % 10);
            $isReviewed = $v2Status !== VersionStatus::Pending;
            $reviewerId = $isReviewed ? $reviewerIds[($idx + 2) % count($reviewerIds)] : null;

            $v2Rows[] = [
                'versionable_type' => $answerTransMorph,
                'versionable_id' => $at->id,
                'version_number' => 2,
                'base_version_id' => $baseId,
                'snapshot' => $this->encodeJson([
                    'language_id' => $at->language_id,
                    'short_answer' => $at->short_answer,
                    'detailed_answer' => $at->detailed_answer."\n\n[Ref: توثيق إضافي مقترح في المراجعة الثانية - طبعة دار المنهاج].",
                ]),
                'status' => $v2Status->value,
                'submitted_by' => $contributorIds[($idx + 9) % count($contributorIds)],
                'reviewed_by' => $reviewerId,
                'reviewed_at' => $isReviewed ? $createdAt->addHours(4) : null,
                'created_at' => $createdAt,
            ];
        }

        $this->chunkedUpsert(
            'versions',
            $v2Rows,
            ['versionable_type', 'versionable_id', 'version_number'],
            ['base_version_id', 'snapshot', 'status', 'submitted_by', 'reviewed_by', 'reviewed_at'],
        );

        // Derived v3 chain on 20 approved v2 AnswerTranslations to demonstrate multi-hop base_version_id history
        $v3Rows = [];
        $approvedV2Versions = DB::table('versions')
            ->where('version_number', 2)
            ->where('status', VersionStatus::Approved->value)
            ->orderBy('id')
            ->limit(20)
            ->get();

        foreach ($approvedV2Versions as $idx => $v2) {
            $createdAt = CarbonImmutable::now()->subDays(5)->addHours($idx);
            $v3Rows[] = [
                'versionable_type' => $v2->versionable_type,
                'versionable_id' => (int) $v2->versionable_id,
                'version_number' => 3,
                'base_version_id' => (int) $v2->id,
                'snapshot' => $v2->snapshot,
                'status' => VersionStatus::Pending->value,
                'submitted_by' => $translatorIds[$idx % count($translatorIds)],
                'reviewed_by' => null,
                'reviewed_at' => null,
                'created_at' => $createdAt,
            ];
        }

        $this->chunkedUpsert(
            'versions',
            $v3Rows,
            ['versionable_type', 'versionable_id', 'version_number'],
            ['base_version_id', 'snapshot', 'status', 'submitted_by', 'reviewed_by', 'reviewed_at'],
        );

        // === SEED ~280 EDITORIAL VERSION COMMENTS ===
        $existingVcKeys = [];
        foreach (DB::table('version_comments')->get(['version_id', 'comment_type']) as $vc) {
            $existingVcKeys["{$vc->version_id}:{$vc->comment_type}"] = true;
        }

        $targetVersions = DB::table('versions')
            ->orderByDesc('version_number')
            ->orderBy('id')
            ->limit(290)
            ->get();

        $versionCommentRows = [];
        $notificationCandidates = [];

        foreach ($targetVersions as $idx => $ver) {
            $status = VersionStatus::tryFromMixed($ver->status) ?? VersionStatus::Pending;
            $reviewerId = $ver->reviewed_by !== null
                ? (int) $ver->reviewed_by
                : $reviewerIds[$idx % count($reviewerIds)];

            $commentType = match ($status) {
                VersionStatus::Rejected => VersionCommentType::Rejection,
                VersionStatus::Pending => $idx % 2 === 0 ? VersionCommentType::ChangeRequest : VersionCommentType::General,
                VersionStatus::Approved => VersionCommentType::General,
            };

            $commentBody = $this->editorialNoteFor($commentType, (string) $ver->versionable_type, (int) $ver->version_number, $idx);
            $vcKey = "{$ver->id}:{$commentType->value}";
            $verCreatedAt = CarbonImmutable::parse($ver->created_at ?? now());

            if (! isset($existingVcKeys[$vcKey])) {
                $versionCommentRows[] = [
                    'version_id' => (int) $ver->id,
                    'user_id' => $reviewerId,
                    'comment_type' => $commentType->value,
                    'body' => $commentBody,
                    'created_at' => $verCreatedAt->addHours(2),
                    'updated_at' => $verCreatedAt->addHours(2),
                ];
                $existingVcKeys[$vcKey] = true;
            }

            if (count($notificationCandidates) < 180) {
                $notificationCandidates[] = [
                    'version_id' => (int) $ver->id,
                    'versionable_type' => (string) $ver->versionable_type,
                    'versionable_id' => (int) $ver->versionable_id,
                    'version_number' => (int) $ver->version_number,
                    'status' => $status,
                    'submitted_by' => (int) $ver->submitted_by,
                    'reviewed_by' => $ver->reviewed_by !== null ? (int) $ver->reviewed_by : $reviewerId,
                    'summary' => "مراجعة الإصدار رقم #{$ver->version_number} على ({$ver->versionable_type} #{$ver->versionable_id})",
                    'comment_type' => $commentType,
                    'comment_body' => $commentBody,
                    'created_at' => $verCreatedAt->addHours(3),
                ];
            }
        }

        $this->chunkedInsert('version_comments', $versionCommentRows);

        return $notificationCandidates;
    }

    /**
     * Seed ~180 realistic database notifications matching production notification payload schemas
     * and enforcing the `'user'` morph map alias.
     *
     * @param  list<array{
     *     version_id: int,
     *     versionable_type: string,
     *     versionable_id: int,
     *     version_number: int,
     *     status: VersionStatus,
     *     submitted_by: int,
     *     reviewed_by: int|null,
     *     summary: string,
     *     comment_type: VersionCommentType,
     *     comment_body: string|null,
     *     created_at: CarbonImmutable
     * }>  $candidates
     */
    private function seedModerationNotifications(array $candidates): void
    {
        if ($candidates === []) {
            return;
        }

        /** @var array<int, string> $userNamesById */
        $userNamesById = User::withTrashed()
            ->pluck('name', 'id')
            ->map(static fn (mixed $name): string => (string) $name)
            ->all();

        /** @var list<int> $moderatorIds */
        $moderatorIds = User::query()
            ->role([RoleName::Reviewer->value, RoleName::Admin->value, RoleName::SuperAdmin->value])
            ->where('is_active', true)
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($moderatorIds === []) {
            return;
        }

        $userMorphAlias = (new User)->getMorphClass();
        $notificationRows = [];

        foreach ($candidates as $idx => $item) {
            $isUnread = $idx % 3 !== 0;
            $readAt = $isUnread ? null : $item['created_at']->addHours(6);

            if ($item['status'] === VersionStatus::Pending) {
                $recipientId = $moderatorIds[$idx % count($moderatorIds)];
                $authorName = $userNamesById[$item['submitted_by']] ?? 'BAYAN Contributor';

                $notificationRows[] = [
                    'id' => $this->deterministicUuid("queued:{$item['version_id']}:{$recipientId}"),
                    'type' => SubmissionQueuedForReviewNotification::class,
                    'notifiable_type' => $userMorphAlias,
                    'notifiable_id' => $recipientId,
                    'data' => $this->encodeJson([
                        'event' => 'submission.queued_for_review',
                        'version_id' => $item['version_id'],
                        'versionable_type' => $item['versionable_type'],
                        'versionable_id' => $item['versionable_id'],
                        'version_number' => $item['version_number'],
                        'submitted_by' => $authorName,
                        'summary' => $item['summary'],
                    ]),
                    'read_at' => $readAt,
                    'created_at' => $item['created_at'],
                    'updated_at' => $readAt ?? $item['created_at'],
                ];

                continue;
            }

            $recipientId = $item['submitted_by'];
            $reviewerName = $userNamesById[$item['reviewed_by'] ?? 0] ?? 'BAYAN Reviewer';

            $notificationRows[] = [
                'id' => $this->deterministicUuid("reviewed:{$item['version_id']}:{$recipientId}"),
                'type' => SubmissionReviewedNotification::class,
                'notifiable_type' => $userMorphAlias,
                'notifiable_id' => $recipientId,
                'data' => $this->encodeJson([
                    'event' => 'submission.reviewed',
                    'version_id' => $item['version_id'],
                    'versionable_type' => $item['versionable_type'],
                    'versionable_id' => $item['versionable_id'],
                    'version_number' => $item['version_number'],
                    'decision' => $item['status']->wireValue(),
                    'reviewer' => $reviewerName,
                    'comment_type' => $item['comment_type']->wireValue(),
                    'comment_body' => $item['comment_body'],
                ]),
                'read_at' => $readAt,
                'created_at' => $item['created_at'],
                'updated_at' => $readAt ?? $item['created_at'],
            ];
        }

        $this->chunkedUpsert(
            'notifications',
            $notificationRows,
            ['id'],
            ['data', 'read_at', 'updated_at'],
        );
    }

    /**
     * @return list<array{lang: string, body: string}>
     */
    private function commentTemplates(): array
    {
        return [
            [
                'lang' => 'ar',
                'body' => 'تحرير منهجي رصين في المسألة (#%d)؛ أعجبني بشكل خاص التفريق الدقيق بين اللزوم العقلي القطعي وبين العادة التجريبية المتكررة.',
            ],
            [
                'lang' => 'ar',
                'body' => 'جزاكم الله خيراً على توثيق المصادر الأصلية في الجواب المفصل للسؤال (#%d)؛ هل يمكن مستقبلاً إضافة إحالة موسعة لكلام الشاطبي في الموافقات حول هذا الأصل؟',
            ],
            [
                'lang' => 'en',
                'body' => 'Excellent two-tier synthesis on entry #%d. Separating the foundational premise from empirical spin makes the deductive closure crystal clear.',
            ],
            [
                'lang' => 'ar',
                'body' => 'نقطة جوهرية في نقاش السؤال (#%d): كثير من الإشكالات المعاصرة تنحلّ فور ضبط المصطلح وعزل المقدمات المادية المضمرة قبل الخوض في التفاصيل.',
            ],
            [
                'lang' => 'en',
                'body' => 'The inline primary-source citations attached to question #%d provide a strong bridge between classical kalam methodology and contemporary analytic epistemology.',
            ],
            [
                'lang' => 'fr',
                'body' => 'Analyse très structurée sur la question #%d : la progression des étapes méthodologiques éclaire parfaitement la cohérence de la démonstration.',
            ],
            [
                'lang' => 'tr',
                'body' => '#%d numaralı sorudaki metodolojik adımlar ve birincil kaynak atıfları konunun bütünlüğünü çok berrak biçimde ortaya koymuş.',
            ],
            [
                'lang' => 'ur',
                'body' => 'سوال نمبر #%d کے تفصیلی جواب میں عقلی اور نقلی دلائل کی ترتیب اور مستند حوالہ جات نہایت جامع اور مدلل ہیں۔',
            ],
            [
                'lang' => 'ar',
                'body' => 'استفدت كثيراً من تسلسل خطوات المنهجية في هذا المبحث (#%d)، لا سيما المقارنة بين التفسير التوحيدي التكاملي ومأزق الاختزالية المادية.',
            ],
            [
                'lang' => 'en',
                'body' => 'Comparing the independent transmission corroboration here (#%d) with modern source-criticism standards highlights how rigorous classical verification really was.',
            ],
        ];
    }

    private function editorialNoteFor(VersionCommentType $type, string $morphType, int $versionNumber, int $seed): string
    {
        return match ($type) {
            VersionCommentType::Rejection => $seed % 2 === 0
                ? "تعذّر اعتماد الإصدار v{$versionNumber} على ({$morphType}) لوجود إحالة مصدرية غير موثقة برقم الجزء والصفحة؛ يُرجى استكمال التوثيق وإعادة التقديم."
                : "Revision v{$versionNumber} for {$morphType} declined: proposed phrasing blurs the distinction between empirical observation and metaphysical entailment.",
            VersionCommentType::ChangeRequest => $seed % 2 === 0
                ? "الإصدار المقترح v{$versionNumber} على ({$morphType}) متين في الجملة، ويُرجى فقط تدقيق ضبط المصطلح الأصولي في الفقرة الثانية قبل الاعتماد النهائي."
                : "Change request on {$morphType} v{$versionNumber}: please include an explicit `[Ref: ...]` citation anchor supporting the historical comparison.",
            VersionCommentType::General => $seed % 2 === 0
                ? "تمت مراجعة الإصدار v{$versionNumber} لـ ({$morphType}) والتثبت من سلامة الاستدلال ومطابقة التوثيق للمصادر المعتمدة."
                : "Editorial verification complete for {$morphType} v{$versionNumber}: terminology, citations, and methodological structure meet BAYAN publication standards.",
        };
    }

    /**
     * Format an MD5 digest into a deterministic RFC-4122 v4-shaped UUID string.
     */
    private function deterministicUuid(string $seed): string
    {
        $hash = md5('bayan-massive-seed:'.$seed);

        return sprintf(
            '%s-%s-4%s-a%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 13, 3),
            substr($hash, 17, 3),
            substr($hash, 20, 12),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function encodeJson(array $payload): string
    {
        return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $uniqueBy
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
    private function chunkedInsert(string $table, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        foreach (array_chunk($rows, self::CHUNK_SIZE) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }
}
