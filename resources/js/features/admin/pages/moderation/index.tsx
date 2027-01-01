import { Head, Link, setLayoutProps } from '@inertiajs/react';
import {
    GitCompareArrows,
    HelpCircle,
    MessageSquareText,
    ShieldCheck,
} from 'lucide-react';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { Badge } from '@/shared/components/ui/badge/badge';
import { Button } from '@/shared/components/ui/button/button';
import { cn } from '@/shared/lib/utils';
import type { BreadcrumbItem } from '@/shared/types';
import { moderationRoutes } from '../../api/moderation-api';
import type { ModerationQueuePageProps } from '../../types/moderation.types';

const STATUS_TABS = ['pending', 'approved', 'rejected'] as const;

export default function ModerationQueuePage({
    versions,
    pendingQuestions,
    pendingAnswers,
    scope,
    filters,
}: ModerationQueuePageProps) {
    const { t } = useTranslation('common');

    const pageTitle = t('moderation.queueTitle');
    const activeStatus = filters.status || 'pending';

    useEffect(() => {
        setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
            breadcrumbs: [
                {
                    title: pageTitle,
                    href: moderationRoutes.index(),
                },
            ],
        });
    }, [pageTitle]);

    const currentPage = versions.meta?.current_page ?? 1;
    const lastPage = versions.meta?.last_page ?? 1;

    return (
        <>
            <Head title={pageTitle} />

            <div className="mx-auto flex w-full max-w-6xl flex-col gap-8 px-4 py-8 sm:px-6 lg:px-8">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex flex-col gap-1.5">
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
                                {pageTitle}
                            </h1>
                            <Badge
                                variant="secondary"
                                className="gap-1.5 text-xs"
                                data-test="moderation-scope-badge"
                            >
                                <ShieldCheck
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                                <span>
                                    {scope.canReviewContent
                                        ? t('moderation.scopeFullBadge')
                                        : t(
                                              'moderation.scopeTranslationsBadge',
                                          )}
                                </span>
                            </Badge>
                        </div>
                        <p className="max-w-prose text-sm text-muted-foreground">
                            {t('moderation.queueSubtitle')}
                        </p>
                    </div>

                    <div
                        className="flex flex-wrap items-center gap-2"
                        role="group"
                        aria-label={pageTitle}
                        data-test="moderation-status-filters"
                    >
                        {STATUS_TABS.map((statusKey) => (
                            <Link
                                key={statusKey}
                                href={moderationRoutes.queueUrl({
                                    status: statusKey,
                                    versionable_type: filters.versionable_type,
                                })}
                                className={cn(
                                    'inline-flex items-center rounded-full border px-3 py-1.5 text-xs font-medium transition-colors',
                                    activeStatus === statusKey
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-card text-foreground hover:bg-accent',
                                )}
                                data-test={`moderation-filter-${statusKey}`}
                            >
                                {t(`submissions.statuses.${statusKey}`)}
                            </Link>
                        ))}
                    </div>
                </header>

                {/* Version Proposals Queue */}
                <section
                    className="flex flex-col gap-4"
                    aria-labelledby="moderation-versions-heading"
                    data-test="moderation-versions-section"
                >
                    <div className="flex items-center gap-2">
                        <GitCompareArrows
                            className="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <h2
                            id="moderation-versions-heading"
                            className="text-lg font-semibold text-foreground"
                        >
                            {t('submissions.sections.versions')} (
                            {versions.meta?.total ?? versions.data.length})
                        </h2>
                    </div>

                    {versions.data.length === 0 ? (
                        <p
                            className="rounded-xl border border-dashed border-border bg-card/50 p-6 text-sm text-muted-foreground"
                            data-test="moderation-queue-empty"
                        >
                            {t('moderation.emptyQueue')}
                        </p>
                    ) : (
                        <ul className="flex flex-col gap-3">
                            {versions.data.map((version) => (
                                <li
                                    key={version.id}
                                    className="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-border bg-card p-5"
                                    data-test={`moderation-version-row-${version.id}`}
                                >
                                    <div className="flex flex-col gap-1.5">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Badge variant="secondary">
                                                {t(
                                                    `versions.entityTypes.${version.versionable_type}`,
                                                    {
                                                        defaultValue:
                                                            version.versionable_type,
                                                    },
                                                )}
                                            </Badge>
                                            <span className="text-sm font-semibold text-foreground">
                                                #{version.versionable_id} ·{' '}
                                                {t('versions.versionNumber', {
                                                    number: version.version_number,
                                                })}
                                            </span>
                                            <Badge
                                                variant="outline"
                                                className="text-[11px]"
                                            >
                                                {t(
                                                    `submissions.statuses.${version.status}`,
                                                )}
                                            </Badge>
                                        </div>

                                        <div className="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                                            {version.submitter && (
                                                <span>
                                                    {t('versions.submittedBy', {
                                                        name: version.submitter
                                                            .name,
                                                    })}
                                                </span>
                                            )}
                                            {version.base_version_id ===
                                                null && (
                                                <span>
                                                    {t(
                                                        'versions.initialVersion',
                                                    )}
                                                </span>
                                            )}
                                        </div>
                                    </div>

                                    <Button
                                        variant="default"
                                        size="sm"
                                        asChild
                                        className="gap-1.5"
                                        data-test={`open-diff-studio-${version.id}`}
                                    >
                                        <Link
                                            href={moderationRoutes.studioUrl(
                                                version.id,
                                            )}
                                        >
                                            <GitCompareArrows
                                                className="size-3.5"
                                                aria-hidden="true"
                                            />
                                            <span>
                                                {t('moderation.openDiffStudio')}
                                            </span>
                                        </Link>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}

                    {lastPage > 1 && (
                        <nav
                            aria-label={t('navigation.paginationAriaLabel')}
                            className="flex items-center justify-between gap-3 pt-2"
                        >
                            {currentPage > 1 ? (
                                <Button variant="outline" size="sm" asChild>
                                    <Link
                                        href={moderationRoutes.queueUrl({
                                            status: activeStatus,
                                            versionable_type:
                                                filters.versionable_type,
                                            page: currentPage - 1,
                                        })}
                                    >
                                        {t('actions.previous')}
                                    </Link>
                                </Button>
                            ) : (
                                <span />
                            )}

                            {currentPage < lastPage && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link
                                        href={moderationRoutes.queueUrl({
                                            status: activeStatus,
                                            versionable_type:
                                                filters.versionable_type,
                                            page: currentPage + 1,
                                        })}
                                    >
                                        {t('actions.next')}
                                    </Link>
                                </Button>
                            )}
                        </nav>
                    )}
                </section>

                {/* Pending Initial Questions & Answers Summary Panels for Full Moderators */}
                {(scope.canModerateQuestions || scope.canModerateAnswers) && (
                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        {scope.canModerateQuestions && (
                            <section
                                className="flex flex-col gap-3 rounded-xl border border-border bg-card p-5"
                                data-test="moderation-pending-questions-panel"
                            >
                                <div className="flex items-center gap-2">
                                    <HelpCircle
                                        className="size-4 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <h2 className="text-base font-semibold text-foreground">
                                        {t(
                                            'moderation.initialQuestionsHeading',
                                        )}{' '}
                                        ({pendingQuestions.length})
                                    </h2>
                                </div>

                                {pendingQuestions.length === 0 ? (
                                    <p className="text-xs text-muted-foreground">
                                        {t('submissions.empty.questions')}
                                    </p>
                                ) : (
                                    <ul className="flex flex-col gap-2.5">
                                        {pendingQuestions.map((question) => (
                                            <li
                                                key={question.id}
                                                className="flex flex-col gap-1 rounded-lg border border-border/70 bg-muted/20 p-3 text-xs"
                                            >
                                                <span
                                                    dir="auto"
                                                    className="font-semibold text-foreground"
                                                >
                                                    {question.title ??
                                                        `#${question.id}`}
                                                </span>
                                                {question.author_name && (
                                                    <span className="text-muted-foreground">
                                                        {t(
                                                            'attribution.byAuthor',
                                                            {
                                                                name: question.author_name,
                                                            },
                                                        )}
                                                    </span>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                        )}

                        {scope.canModerateAnswers && (
                            <section
                                className="flex flex-col gap-3 rounded-xl border border-border bg-card p-5"
                                data-test="moderation-pending-answers-panel"
                            >
                                <div className="flex items-center gap-2">
                                    <MessageSquareText
                                        className="size-4 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <h2 className="text-base font-semibold text-foreground">
                                        {t('moderation.initialAnswersHeading')}{' '}
                                        ({pendingAnswers.length})
                                    </h2>
                                </div>

                                {pendingAnswers.length === 0 ? (
                                    <p className="text-xs text-muted-foreground">
                                        {t('submissions.empty.answers')}
                                    </p>
                                ) : (
                                    <ul className="flex flex-col gap-2.5">
                                        {pendingAnswers.map((answer) => (
                                            <li
                                                key={answer.id}
                                                className="flex flex-col gap-1 rounded-lg border border-border/70 bg-muted/20 p-3 text-xs"
                                            >
                                                <span
                                                    dir="auto"
                                                    className="font-semibold text-foreground"
                                                >
                                                    {answer.short_answer ??
                                                        `#${answer.id}`}
                                                </span>
                                                <span className="text-muted-foreground">
                                                    {t(
                                                        'submissions.stepsCount',
                                                        {
                                                            count: answer.methodology_steps_count,
                                                        },
                                                    )}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}
