import { Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import {
    Archive,
    ArrowLeft,
    ArrowRight,
    GitCommitHorizontal,
    MessageSquareText,
} from 'lucide-react';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { Badge } from '@/shared/components/ui/badge/badge';
import { Button } from '@/shared/components/ui/button/button';
import { DEFAULT_LOCALE, getLocaleDirection } from '@/shared/lib/localization';
import type { BreadcrumbItem } from '@/shared/types';
import { versionsRoutes } from '../api/versions-api';
import type {
    VersionCommentItem,
    VersionHistoryItem,
    VersionHistoryPageProps,
    VersionStatus,
} from '../types/version.types';

function statusBadgeClasses(status: VersionStatus): string {
    switch (status) {
        case 'approved':
            return 'border-emerald-500/35 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300';
        case 'rejected':
            return 'border-destructive/35 bg-destructive/10 text-destructive';
        default:
            return 'border-amber-500/35 bg-amber-500/10 text-amber-700 dark:text-amber-300';
    }
}

function formatSnapshotFieldValue(value: unknown): string {
    if (value === null || value === undefined) {
        return '—';
    }

    if (typeof value === 'string') {
        return value;
    }

    if (
        typeof value === 'number' ||
        typeof value === 'boolean' ||
        typeof value === 'bigint'
    ) {
        return `${value}`;
    }

    if (Array.isArray(value)) {
        return value.length === 0
            ? '[]'
            : value.map((entry) => formatSnapshotFieldValue(entry)).join(', ');
    }

    return JSON.stringify(value) ?? '';
}

function SnapshotFieldsCard({
    snapshot,
}: {
    snapshot: Record<string, unknown> | null;
}) {
    const { t } = useTranslation('common');

    if (snapshot === null) {
        return (
            <p className="rounded-lg border border-dashed border-border bg-muted/20 p-3.5 text-xs text-muted-foreground">
                {t('versions.snapshotRedacted')}
            </p>
        );
    }

    const entries = Object.entries(snapshot);

    if (entries.length === 0) {
        return null;
    }

    return (
        <div
            className="flex flex-col gap-3 rounded-lg border border-border bg-muted/20 p-4"
            data-test="version-snapshot-card"
        >
            <span className="text-xs font-semibold text-foreground">
                {t('versions.snapshotHeading')}
            </span>
            <dl className="grid grid-cols-1 gap-3">
                {entries.map(([fieldKey, fieldValue]) => (
                    <div key={fieldKey} className="flex flex-col gap-1">
                        <dt className="text-[11px] font-medium text-muted-foreground">
                            {t(`versions.fields.${fieldKey}`, {
                                defaultValue: fieldKey,
                            })}
                        </dt>
                        <dd
                            dir="auto"
                            className="text-sm leading-relaxed whitespace-pre-line text-foreground"
                        >
                            {formatSnapshotFieldValue(fieldValue)}
                        </dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}

function VersionCommentsThread({
    comments,
}: {
    comments: VersionCommentItem[];
}) {
    const { t } = useTranslation('common');

    if (comments.length === 0) {
        return null;
    }

    return (
        <div
            className="flex flex-col gap-2.5 rounded-lg border border-border bg-muted/30 p-3.5"
            data-test="version-comments-thread"
        >
            <div className="flex items-center gap-1.5 text-xs font-semibold text-foreground">
                <MessageSquareText
                    className="size-3.5 text-muted-foreground"
                    aria-hidden="true"
                />
                <span>{t('submissions.feedbackHeading')}</span>
            </div>
            <ul className="flex flex-col gap-2.5">
                {comments.map((comment) => (
                    <li
                        key={comment.id}
                        className="flex flex-col gap-1 border-t border-border/60 pt-2 text-xs first:border-t-0 first:pt-0"
                    >
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="outline" className="text-[10px]">
                                {t(
                                    `submissions.commentTypes.${comment.comment_type}`,
                                )}
                            </Badge>
                            {comment.author && (
                                <span className="font-medium text-muted-foreground">
                                    {comment.author.name}
                                </span>
                            )}
                        </div>
                        <p
                            dir="auto"
                            className="leading-relaxed text-foreground"
                        >
                            {comment.body}
                        </p>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function VersionTimelineEntry({ version }: { version: VersionHistoryItem }) {
    const { t } = useTranslation('common');

    return (
        <li
            className="relative flex flex-col gap-4 rounded-xl border border-border bg-card p-5"
            data-test={`version-history-item-${version.version_number}`}
        >
            <header className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="inline-flex items-center gap-1.5 text-sm font-semibold text-foreground">
                        <GitCommitHorizontal
                            className="size-4 text-primary"
                            aria-hidden="true"
                        />
                        {t('versions.versionNumber', {
                            number: version.version_number,
                        })}
                    </span>

                    <Badge
                        variant="outline"
                        className={statusBadgeClasses(version.status)}
                    >
                        {t(`submissions.statuses.${version.status}`)}
                    </Badge>

                    <Badge variant="secondary" className="text-[11px]">
                        {version.base_version_id !== null
                            ? t('versions.basedOnVersion', {
                                  id: version.base_version_id,
                              })
                            : t('versions.initialVersion')}
                    </Badge>
                </div>

                <div className="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                    {version.submitter && (
                        <span>
                            {t('versions.submittedBy', {
                                name: version.submitter.name,
                            })}
                        </span>
                    )}
                    {version.reviewer && (
                        <span>
                            {t('versions.reviewedBy', {
                                name: version.reviewer.name,
                            })}
                        </span>
                    )}
                </div>
            </header>

            <SnapshotFieldsCard snapshot={version.snapshot} />

            <VersionCommentsThread comments={version.comments} />
        </li>
    );
}

export default function VersionHistoryPage({
    target,
    versions,
}: VersionHistoryPageProps) {
    const { locale } = usePage().props;
    const { t, i18n: activeI18n } = useTranslation('common');

    const activeCode =
        locale?.active.code ?? activeI18n.resolvedLanguage ?? DEFAULT_LOCALE;
    const activeDirection = getLocaleDirection(
        activeCode,
        locale?.active.direction,
    );
    const isRtl = activeDirection === 'rtl';
    const BackIcon = isRtl ? ArrowRight : ArrowLeft;

    const entityLabel = t(`versions.entityTypes.${target.versionable_type}`, {
        defaultValue: target.versionable_type,
    });
    const pageTitle = `${t('versions.historyPageTitle')} — ${entityLabel} #${target.versionable_id}`;

    const backHref =
        target.question_id !== null
            ? versionsRoutes.questionUrl(target.question_id, activeCode)
            : versionsRoutes.questionsIndexUrl(activeCode);
    const backText =
        target.question_id !== null
            ? t('versions.backToQuestion')
            : t('versions.backToQuestions');

    useEffect(() => {
        const crumbs: BreadcrumbItem[] = [
            {
                title: t('navigation.questions'),
                href: versionsRoutes.questionsIndexUrl(activeCode),
            },
        ];

        if (target.question_id !== null) {
            crumbs.push({
                title: `#${target.question_id}`,
                href: versionsRoutes.questionUrl(
                    target.question_id,
                    activeCode,
                ),
            });
        }

        crumbs.push({
            title: t('versions.historyPageTitle'),
            href: versionsRoutes.historyUrl(
                target.versionable_type,
                target.versionable_id,
                activeCode,
            ),
        });

        setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
            breadcrumbs: crumbs,
        });
    }, [
        activeCode,
        t,
        target.question_id,
        target.versionable_id,
        target.versionable_type,
    ]);

    const currentPage = versions.meta?.current_page ?? 1;
    const lastPage = versions.meta?.last_page ?? 1;

    return (
        <>
            <Head title={pageTitle} />

            <div className="mx-auto flex w-full max-w-4xl flex-col gap-6 px-4 py-8 sm:px-6 lg:px-8">
                <div>
                    <Button variant="ghost" size="sm" className="-ms-2" asChild>
                        <Link href={backHref}>
                            <BackIcon className="size-4" aria-hidden="true" />
                            <span>{backText}</span>
                        </Link>
                    </Button>
                </div>

                <header className="flex flex-col gap-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge variant="secondary">{entityLabel}</Badge>
                        <span className="text-xs text-muted-foreground">
                            #{target.versionable_id}
                        </span>
                    </div>
                    <h1 className="text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
                        {t('versions.historyPageTitle')}
                    </h1>
                    {target.label && (
                        <p
                            dir="auto"
                            className="text-sm font-medium text-foreground/90"
                        >
                            {target.label}
                        </p>
                    )}
                    <p className="text-sm text-muted-foreground">
                        {t('versions.historySubtitle')}
                    </p>
                </header>

                {target.is_deleted && (
                    <aside
                        role="status"
                        className="flex items-start gap-3 rounded-xl border border-amber-500/35 bg-amber-500/10 p-4 text-xs text-foreground"
                        data-test="deleted-target-history-banner"
                    >
                        <Archive
                            className="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400"
                            aria-hidden="true"
                        />
                        <p className="leading-relaxed">
                            {t('versions.deletedTargetNotice')}
                        </p>
                    </aside>
                )}

                {versions.data.length === 0 ? (
                    <p
                        className="rounded-xl border border-dashed border-border bg-card/50 p-6 text-sm text-muted-foreground"
                        data-test="version-history-empty"
                    >
                        {t('versions.emptyHistory')}
                    </p>
                ) : (
                    <ol
                        className="flex flex-col gap-4"
                        data-test="version-history-timeline"
                    >
                        {versions.data.map((version) => (
                            <VersionTimelineEntry
                                key={version.id}
                                version={version}
                            />
                        ))}
                    </ol>
                )}

                {lastPage > 1 && (
                    <nav
                        aria-label={t('navigation.paginationAriaLabel')}
                        className="flex items-center justify-between gap-3 border-t border-border pt-4"
                        data-test="version-history-pagination"
                    >
                        {currentPage > 1 ? (
                            <Button variant="outline" size="sm" asChild>
                                <Link
                                    href={versionsRoutes.historyUrl(
                                        target.versionable_type,
                                        target.versionable_id,
                                        activeCode,
                                        currentPage - 1,
                                    )}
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
                                    href={versionsRoutes.historyUrl(
                                        target.versionable_type,
                                        target.versionable_id,
                                        activeCode,
                                        currentPage + 1,
                                    )}
                                >
                                    {t('actions.next')}
                                </Link>
                            </Button>
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}
