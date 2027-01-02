import type {
    PaginatedVersionHistory,
    VersionableMorphType,
    VersionCommentItem,
    VersionStatus,
} from '@/features/versions';

export type ModerationScopeSummary = {
    canReviewContent: boolean;
    canReviewTranslations: boolean;
    canModerateQuestions: boolean;
    canModerateAnswers: boolean;
};

export type FieldDiffEntry = {
    field: string;
    before: unknown;
    after: unknown;
    current_live: unknown;
    changed: boolean;
    conflicted: boolean;
};

export type AnswerPublishabilityCheck = {
    is_publishable: boolean;
    missing_requirements: string[];
};

export type VersionActorInfo = {
    id: number;
    name: string;
};

export type VersionDiffPayload = {
    version_id: number;
    versionable_type: VersionableMorphType;
    versionable_id: number;
    version_number: number;
    status: VersionStatus;
    base_version_id: number | null;
    base_version_number: number | null;
    latest_approved_version_id: number | null;
    latest_approved_version_number: number | null;
    has_base_conflict: boolean;
    is_target_deleted: boolean;
    base_snapshot: Record<string, unknown> | null;
    proposed_snapshot: Record<string, unknown>;
    latest_approved_snapshot: Record<string, unknown> | null;
    field_diffs: FieldDiffEntry[];
    answer_publishability: AnswerPublishabilityCheck | null;
    submitted_by: number | null;
    submitter: VersionActorInfo | null;
    reviewed_by: number | null;
    reviewer: VersionActorInfo | null;
    reviewed_at: string | null;
    created_at: string | null;
    comments: VersionCommentItem[];
};

export type PendingQuestionQueueItem = {
    id: number;
    title: string | null;
    language_code: string | null;
    author_name: string | null;
    created_at: string | null;
};

export type PendingAnswerQueueItem = {
    id: number;
    question_id: number;
    question_title: string | null;
    short_answer: string | null;
    methodology_steps_count: number;
    author_name: string | null;
    created_at: string | null;
};

export type ModerationQueueFilters = {
    status: string;
    versionable_type: string | null;
    language?: string | null;
};

export type ModerationQueuePageProps = {
    versions: PaginatedVersionHistory;
    pendingQuestions: PendingQuestionQueueItem[];
    pendingAnswers: PendingAnswerQueueItem[];
    scope: ModerationScopeSummary;
    availableTypes?: VersionableMorphType[];
    filters: ModerationQueueFilters;
};

export type ModerationStudioShowPageProps = {
    diff: VersionDiffPayload;
    scope: ModerationScopeSummary;
};
