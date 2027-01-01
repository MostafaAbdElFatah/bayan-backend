export type VersionableMorphType =
    | 'question'
    | 'question_translation'
    | 'answer'
    | 'answer_translation'
    | 'methodology_step'
    | 'methodology_step_translation'
    | 'comment'
    | 'category_translation'
    | 'tag_translation';

export type VersionStatus = 'pending' | 'approved' | 'rejected';

export type VersionCommentType = 'general' | 'change_request' | 'rejection';

export type VersionActorSummary = {
    id: number;
    name: string;
};

export type VersionCommentItem = {
    id: number;
    version_id: number;
    comment_type: VersionCommentType;
    body: string;
    author: VersionActorSummary | null;
    created_at: string | null;
};

export type VersionHistoryItem = {
    id: number;
    versionable_type: VersionableMorphType;
    versionable_id: number;
    version_number: number;
    base_version_id: number | null;
    status: VersionStatus;
    snapshot: Record<string, unknown> | null;
    submitted_by: number;
    submitter: VersionActorSummary | null;
    reviewed_by: number | null;
    reviewer: VersionActorSummary | null;
    reviewed_at: string | null;
    created_at: string;
    comments: VersionCommentItem[];
};

export type PaginatedVersionHistory = {
    data: VersionHistoryItem[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        last_page?: number;
        per_page: number;
        total: number;
    };
};

export type VersionHistoryTargetSummary = {
    versionable_type: VersionableMorphType;
    versionable_id: number;
    is_deleted: boolean;
    question_id: number | null;
    label: string | null;
};

export type VersionHistoryPageProps = {
    target: VersionHistoryTargetSummary;
    versions: PaginatedVersionHistory;
};

export type EntityRevisionMeta = {
    latest_approved_version_id: number | null;
    approved_versions_count: number;
};

export type QuestionRevisionSummary = {
    question: EntityRevisionMeta;
    question_translation: Record<number, EntityRevisionMeta>;
    answer_translation: Record<number, EntityRevisionMeta>;
    answer_available_languages: Record<number, string[]>;
};

export type QuestionTranslationProposalTarget = {
    kind: 'question_translation';
    parentId: number;
    translationId: number;
    baseVersionId: number | null;
    currentLanguageCode: string;
    existingLanguageCodes: string[];
    initialTitle: string;
    initialBody: string;
};

export type AnswerTranslationProposalTarget = {
    kind: 'answer_translation';
    parentId: number;
    translationId: number;
    baseVersionId: number | null;
    currentLanguageCode: string;
    existingLanguageCodes: string[];
    initialShortAnswer: string;
    initialDetailedAnswer: string;
};

export type VersionProposalTarget =
    | QuestionTranslationProposalTarget
    | AnswerTranslationProposalTarget;
