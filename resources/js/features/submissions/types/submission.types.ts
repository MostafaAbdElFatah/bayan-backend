export type SubmissionStatus = 'pending' | 'approved' | 'rejected';

export type SubmissionCommentType = 'general' | 'change_request' | 'rejection';

export type ReviewerSummary = {
    id: number;
    name: string;
};

export type SubmissionFeedbackItem = {
    id: number;
    comment_type: SubmissionCommentType;
    body: string;
    author_name: string | null;
    created_at: string | null;
};

export type SubmittedQuestionItem = {
    id: number;
    status: SubmissionStatus;
    title: string | null;
    language_code: string | null;
    created_at: string | null;
    reviewed_at: string | null;
    reviewer: ReviewerSummary | null;
    feedback: SubmissionFeedbackItem[];
};

export type SubmittedAnswerItem = {
    id: number;
    question_id: number;
    question_title: string | null;
    status: SubmissionStatus;
    short_answer: string | null;
    language_code: string | null;
    methodology_steps_count: number;
    can_delete: boolean;
    created_at: string | null;
    reviewed_at: string | null;
    reviewer: ReviewerSummary | null;
    feedback: SubmissionFeedbackItem[];
};

export type SubmittedVersionItem = {
    id: number;
    versionable_type: string;
    versionable_id: number;
    version_number: number;
    status: SubmissionStatus;
    created_at: string | null;
    reviewed_at: string | null;
    reviewer: ReviewerSummary | null;
    comments: SubmissionFeedbackItem[];
};

export type SubmissionsIndexPageProps = {
    questions: SubmittedQuestionItem[];
    answers: SubmittedAnswerItem[];
    versions: SubmittedVersionItem[];
};
