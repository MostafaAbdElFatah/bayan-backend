import { Form, Head, Link, setLayoutProps } from '@inertiajs/react';
import {
    ExternalLink,
    GitCommitHorizontal,
    HelpCircle,
    MessageSquareText,
    Plus,
    Trash2,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Badge } from '@/shared/components/ui/badge/badge';
import { Button } from '@/shared/components/ui/button/button';
import { cn } from '@/shared/lib/utils';
import type { BreadcrumbItem } from '@/shared/types';
import { submissionsRoutes } from '../api/submissions-api';
import type {
    SubmissionFeedbackItem,
    SubmissionsIndexPageProps,
    SubmissionStatus,
} from '../types/submission.types';

type StatusFilter = 'all' | SubmissionStatus;

function statusBadgeClasses(status: SubmissionStatus): string {
    switch (status) {
        case 'approved':
            return 'border-emerald-500/35 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300';
        case 'rejected':
            return 'border-destructive/35 bg-destructive/10 text-destructive';
        default:
            return 'border-amber-500/35 bg-amber-500/10 text-amber-700 dark:text-amber-300';
    }
}

function FeedbackList({ items }: { items: SubmissionFeedbackItem[] }) {
    const { t } = useTranslation('common');

    if (items.length === 0) {
        return null;
    }

    return (
        <div
            className="flex flex-col gap-2 rounded-lg border border-border bg-muted/30 p-3"
            data-test="submission-feedback-list"
        >
            <span className="text-xs font-semibold text-foreground">
                {t('submissions.feedbackHeading')}
            </span>
            <ul className="flex flex-col gap-2">
                {items.map((item) => (
                    <li
                        key={item.id}
                        className="flex flex-col gap-1 text-xs text-foreground"
                    >
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="outline" className="text-[10px]">
                                {t(
                                    `submissions.commentTypes.${item.comment_type}`,
                                )}
                            </Badge>
                            {item.author_name && (
                                <span className="text-muted-foreground">
                                    {item.author_name}
                                </span>
                            )}
                        </div>
                        <p dir="auto" className="leading-relaxed">
                            {item.body}
                        </p>
                    </li>
                ))}
            </ul>
        </div>
    );
}

export default function SubmissionsIndexPage({
    questions,
    answers,
    versions,
}: SubmissionsIndexPageProps) {
    const { t } = useTranslation('common');
    const [statusFilter, setStatusFilter] = useState<StatusFilter>('all');

    const pageTitle = t('submissions.pageTitle');

    useEffect(() => {
        setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
            breadcrumbs: [
                {
                    title: pageTitle,
                    href: submissionsRoutes.index(),
                },
            ],
        });
    }, [pageTitle]);

    const allItems = [...questions, ...answers, ...versions];
    const counts: Record<StatusFilter, number> = {
        all: allItems.length,
        pending: allItems.filter((item) => item.status === 'pending').length,
        approved: allItems.filter((item) => item.status === 'approved').length,
        rejected: allItems.filter((item) => item.status === 'rejected').length,
    };

    const matchesFilter = (status: SubmissionStatus): boolean =>
        statusFilter === 'all' || status === statusFilter;

    const filteredQuestions = questions.filter((item) =>
        matchesFilter(item.status),
    );
    const filteredAnswers = answers.filter((item) =>
        matchesFilter(item.status),
    );
    const filteredVersions = versions.filter((item) =>
        matchesFilter(item.status),
    );

    const filterTabs: StatusFilter[] = [
        'all',
        'pending',
        'approved',
        'rejected',
    ];

    return (
        <>
            <Head title={pageTitle} />

            <div className="mx-auto flex w-full max-w-5xl flex-col gap-8 px-4 py-8 sm:px-6 lg:px-8">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex flex-col gap-1.5">
                        <h1 className="text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
                            {pageTitle}
                        </h1>
                        <p className="max-w-prose text-sm text-muted-foreground sm:text-base">
                            {t('submissions.subtitle')}
                        </p>
                    </div>

                    <Button size="sm" asChild className="gap-1.5">
                        <Link href={submissionsRoutes.createQuestion()}>
                            <Plus className="size-4" aria-hidden="true" />
                            <span>{t('submissions.actions.askQuestion')}</span>
                        </Link>
                    </Button>
                </header>

                {/* Status Filter Pills */}
                <div
                    className="flex flex-wrap items-center gap-2"
                    role="group"
                    aria-label={pageTitle}
                    data-test="submissions-status-filters"
                >
                    {filterTabs.map((tab) => (
                        <button
                            key={tab}
                            type="button"
                            onClick={() => setStatusFilter(tab)}
                            className={cn(
                                'inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-medium transition-colors',
                                statusFilter === tab
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-card text-foreground hover:bg-accent',
                            )}
                            data-test={`submissions-filter-${tab}`}
                        >
                            <span>{t(`submissions.filters.${tab}`)}</span>
                            <span className="opacity-75">({counts[tab]})</span>
                        </button>
                    ))}
                </div>

                {/* Submitted Questions */}
                <section
                    className="flex flex-col gap-3"
                    aria-labelledby="submitted-questions-heading"
                    data-test="submitted-questions-section"
                >
                    <div className="flex items-center gap-2">
                        <HelpCircle
                            className="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <h2
                            id="submitted-questions-heading"
                            className="text-lg font-semibold text-foreground"
                        >
                            {t('submissions.sections.questions')} (
                            {filteredQuestions.length})
                        </h2>
                    </div>

                    {filteredQuestions.length === 0 ? (
                        <p className="rounded-xl border border-dashed border-border bg-card/50 p-5 text-sm text-muted-foreground">
                            {t('submissions.empty.questions')}
                        </p>
                    ) : (
                        <ul className="flex flex-col gap-3">
                            {filteredQuestions.map((question) => (
                                <li
                                    key={question.id}
                                    className="flex flex-col gap-3 rounded-xl border border-border bg-card p-5"
                                    data-test={`submitted-question-${question.id}`}
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="flex flex-col gap-1">
                                            <span
                                                dir="auto"
                                                className="text-base font-medium text-foreground"
                                            >
                                                {question.title ??
                                                    `#${question.id}`}
                                            </span>
                                            <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                                <Badge
                                                    variant="outline"
                                                    className={statusBadgeClasses(
                                                        question.status,
                                                    )}
                                                >
                                                    {t(
                                                        `submissions.statuses.${question.status}`,
                                                    )}
                                                </Badge>
                                                {question.language_code && (
                                                    <span className="uppercase">
                                                        {question.language_code}
                                                    </span>
                                                )}
                                                {question.reviewer && (
                                                    <span>
                                                        {t(
                                                            'submissions.reviewedBy',
                                                            {
                                                                name: question
                                                                    .reviewer
                                                                    .name,
                                                            },
                                                        )}
                                                    </span>
                                                )}
                                            </div>
                                        </div>

                                        {question.status === 'approved' && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                asChild
                                                className="gap-1.5"
                                            >
                                                <Link
                                                    href={submissionsRoutes.showQuestion(
                                                        question.id,
                                                    )}
                                                >
                                                    <ExternalLink
                                                        className="size-3.5"
                                                        aria-hidden="true"
                                                    />
                                                    <span>
                                                        {t(
                                                            'submissions.actions.viewQuestion',
                                                        )}
                                                    </span>
                                                </Link>
                                            </Button>
                                        )}
                                    </div>

                                    <FeedbackList items={question.feedback} />
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {/* Submitted Answers */}
                <section
                    className="flex flex-col gap-3"
                    aria-labelledby="submitted-answers-heading"
                    data-test="submitted-answers-section"
                >
                    <div className="flex items-center gap-2">
                        <MessageSquareText
                            className="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <h2
                            id="submitted-answers-heading"
                            className="text-lg font-semibold text-foreground"
                        >
                            {t('submissions.sections.answers')} (
                            {filteredAnswers.length})
                        </h2>
                    </div>

                    {filteredAnswers.length === 0 ? (
                        <p className="rounded-xl border border-dashed border-border bg-card/50 p-5 text-sm text-muted-foreground">
                            {t('submissions.empty.answers')}
                        </p>
                    ) : (
                        <ul className="flex flex-col gap-3">
                            {filteredAnswers.map((answer) => (
                                <li
                                    key={answer.id}
                                    className="flex flex-col gap-3 rounded-xl border border-border bg-card p-5"
                                    data-test={`submitted-answer-${answer.id}`}
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="flex flex-col gap-1.5">
                                            <Link
                                                href={submissionsRoutes.showQuestion(
                                                    answer.question_id,
                                                )}
                                                dir="auto"
                                                className="text-sm font-semibold text-primary hover:underline"
                                            >
                                                {answer.question_title ??
                                                    `#${answer.question_id}`}
                                            </Link>
                                            {answer.short_answer && (
                                                <p
                                                    dir="auto"
                                                    className="line-clamp-2 text-sm text-foreground/90"
                                                >
                                                    {answer.short_answer}
                                                </p>
                                            )}
                                            <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                                <Badge
                                                    variant="outline"
                                                    className={statusBadgeClasses(
                                                        answer.status,
                                                    )}
                                                >
                                                    {t(
                                                        `submissions.statuses.${answer.status}`,
                                                    )}
                                                </Badge>
                                                <span>
                                                    {t(
                                                        'submissions.stepsCount',
                                                        {
                                                            count: answer.methodology_steps_count,
                                                        },
                                                    )}
                                                </span>
                                                {answer.reviewer && (
                                                    <span>
                                                        {t(
                                                            'submissions.reviewedBy',
                                                            {
                                                                name: answer
                                                                    .reviewer
                                                                    .name,
                                                            },
                                                        )}
                                                    </span>
                                                )}
                                            </div>
                                        </div>

                                        {answer.can_delete && (
                                            <Form
                                                {...submissionsRoutes.destroyAnswerForm(
                                                    answer.id,
                                                )}
                                                options={{
                                                    preserveScroll: true,
                                                }}
                                            >
                                                {({ processing }) => (
                                                    <Button
                                                        type="submit"
                                                        variant="ghost"
                                                        size="sm"
                                                        disabled={processing}
                                                        className="gap-1 text-xs text-destructive hover:text-destructive"
                                                        data-test={`delete-submitted-answer-${answer.id}`}
                                                    >
                                                        <Trash2
                                                            className="size-3.5"
                                                            aria-hidden="true"
                                                        />
                                                        <span>
                                                            {t(
                                                                'submissions.actions.deleteAnswer',
                                                            )}
                                                        </span>
                                                    </Button>
                                                )}
                                            </Form>
                                        )}
                                    </div>

                                    <FeedbackList items={answer.feedback} />
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {/* Revision Proposals */}
                <section
                    className="flex flex-col gap-3"
                    aria-labelledby="submitted-versions-heading"
                    data-test="submitted-versions-section"
                >
                    <div className="flex items-center gap-2">
                        <GitCommitHorizontal
                            className="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <h2
                            id="submitted-versions-heading"
                            className="text-lg font-semibold text-foreground"
                        >
                            {t('submissions.sections.versions')} (
                            {filteredVersions.length})
                        </h2>
                    </div>

                    {filteredVersions.length === 0 ? (
                        <p className="rounded-xl border border-dashed border-border bg-card/50 p-5 text-sm text-muted-foreground">
                            {t('submissions.empty.versions')}
                        </p>
                    ) : (
                        <ul className="flex flex-col gap-3">
                            {filteredVersions.map((version) => (
                                <li
                                    key={version.id}
                                    className="flex flex-col gap-3 rounded-xl border border-border bg-card p-5"
                                    data-test={`submitted-version-${version.id}`}
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex flex-wrap items-center gap-2 text-sm">
                                            <span className="font-medium text-foreground">
                                                {version.versionable_type} #
                                                {version.versionable_id}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {t('submissions.versionLabel', {
                                                    number: version.version_number,
                                                })}
                                            </span>
                                            <Badge
                                                variant="outline"
                                                className={statusBadgeClasses(
                                                    version.status,
                                                )}
                                            >
                                                {t(
                                                    `submissions.statuses.${version.status}`,
                                                )}
                                            </Badge>
                                        </div>

                                        {version.reviewer && (
                                            <span className="text-xs text-muted-foreground">
                                                {t('submissions.reviewedBy', {
                                                    name: version.reviewer.name,
                                                })}
                                            </span>
                                        )}
                                    </div>

                                    <FeedbackList items={version.comments} />
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

SubmissionsIndexPage.layout = {
    breadcrumbs: [
        {
            title: 'My Submissions',
            href: submissionsRoutes.index(),
        },
    ],
};
