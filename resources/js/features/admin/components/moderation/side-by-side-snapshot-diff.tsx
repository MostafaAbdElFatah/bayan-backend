import { AlertTriangle, Archive, ShieldAlert } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Badge } from '@/shared/components/ui/badge/badge';
import { cn } from '@/shared/lib/utils';
import type { VersionDiffPayload } from '../../types/moderation.types';

function formatDiffValue(value: unknown): string {
    if (value === null || value === undefined) {
        return '—';
    }

    if (typeof value === 'string') {
        return value !== '' ? value : '""';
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
            : `[${value.map((entry) => formatDiffValue(entry)).join(', ')}]`;
    }

    return JSON.stringify(value) ?? '';
}

export type SideBySideSnapshotDiffProps = {
    diff: VersionDiffPayload;
};

export function SideBySideSnapshotDiff({ diff }: SideBySideSnapshotDiffProps) {
    const { t } = useTranslation('common');

    const showThreeWayColumns = diff.has_base_conflict;
    const missingRequirements =
        diff.answer_publishability?.missing_requirements ?? [];

    return (
        <section
            className="flex flex-col gap-5"
            aria-labelledby="snapshot-diff-heading"
            data-test="side-by-side-snapshot-diff"
        >
            {diff.is_target_deleted && (
                <aside
                    role="alert"
                    className="flex items-start gap-3 rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-xs text-foreground"
                    data-test="diff-target-deleted-alert"
                >
                    <Archive
                        className="mt-0.5 size-4 shrink-0 text-destructive"
                        aria-hidden="true"
                    />
                    <div className="flex flex-col gap-1">
                        <p className="font-semibold text-destructive">
                            {t('moderation.diff.deletedAlertTitle')}
                        </p>
                        <p className="leading-relaxed text-muted-foreground">
                            {t('moderation.diff.deletedAlertBody')}
                        </p>
                    </div>
                </aside>
            )}

            {diff.has_base_conflict && (
                <aside
                    role="alert"
                    className="flex items-start gap-3 rounded-xl border border-amber-500/45 bg-amber-500/10 p-4 text-xs text-foreground"
                    data-test="diff-stale-base-conflict-alert"
                >
                    <AlertTriangle
                        className="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400"
                        aria-hidden="true"
                    />
                    <div className="flex flex-col gap-1">
                        <p className="font-semibold">
                            {t('moderation.diff.conflictAlertTitle')}
                        </p>
                        <p className="leading-relaxed text-muted-foreground">
                            {t('moderation.diff.conflictAlertBody', {
                                latest:
                                    diff.latest_approved_version_number ??
                                    diff.latest_approved_version_id ??
                                    '?',
                            })}
                        </p>
                    </div>
                </aside>
            )}

            {diff.answer_publishability !== null &&
                !diff.answer_publishability.is_publishable && (
                    <aside
                        role="alert"
                        className="flex items-start gap-3 rounded-xl border border-amber-500/45 bg-amber-500/10 p-4 text-xs text-foreground"
                        data-test="diff-answer-unpublishable-alert"
                    >
                        <ShieldAlert
                            className="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400"
                            aria-hidden="true"
                        />
                        <div className="flex flex-col gap-1">
                            <p className="font-semibold">
                                {t('moderation.diff.unpublishableAlertTitle')}
                            </p>
                            <p className="leading-relaxed text-muted-foreground">
                                {t('moderation.diff.unpublishableAlertBody', {
                                    missing: missingRequirements.join(', '),
                                })}
                            </p>
                        </div>
                    </aside>
                )}

            <div className="flex flex-col gap-3 rounded-xl border border-border bg-card p-5">
                <h2
                    id="snapshot-diff-heading"
                    className="text-base font-semibold text-foreground"
                >
                    {t('moderation.diff.heading')}
                </h2>

                <div className="flex flex-col gap-4">
                    {diff.field_diffs.map((entry) => (
                        <article
                            key={entry.field}
                            className={cn(
                                'flex flex-col gap-3 rounded-lg border p-4',
                                entry.conflicted
                                    ? 'border-destructive/45 bg-destructive/5'
                                    : entry.changed
                                      ? 'border-emerald-500/35 bg-emerald-500/5'
                                      : 'border-border bg-muted/20',
                            )}
                            data-test={`diff-field-${entry.field}`}
                        >
                            <header className="flex flex-wrap items-center justify-between gap-2">
                                <span className="text-xs font-semibold text-foreground">
                                    {t(`versions.fields.${entry.field}`, {
                                        defaultValue: entry.field,
                                    })}
                                </span>

                                <Badge
                                    variant="outline"
                                    className={cn(
                                        'text-[10px]',
                                        entry.conflicted
                                            ? 'border-destructive/45 text-destructive'
                                            : entry.changed
                                              ? 'border-emerald-500/40 text-emerald-700 dark:text-emerald-300'
                                              : 'text-muted-foreground',
                                    )}
                                >
                                    {entry.conflicted
                                        ? t('moderation.diff.conflictedBadge')
                                        : entry.changed
                                          ? t('moderation.diff.changedBadge')
                                          : t('moderation.diff.unchangedBadge')}
                                </Badge>
                            </header>

                            <div
                                className={cn(
                                    'grid grid-cols-1 gap-3',
                                    showThreeWayColumns
                                        ? 'lg:grid-cols-3'
                                        : 'md:grid-cols-2',
                                )}
                            >
                                <div className="flex flex-col gap-1 rounded-md border border-border/70 bg-background p-3">
                                    <span className="text-[11px] font-medium text-muted-foreground">
                                        {t('moderation.diff.baseColumn')}
                                        {diff.base_version_number !== null &&
                                            ` (#${diff.base_version_number})`}
                                    </span>
                                    <p
                                        dir="auto"
                                        className="text-sm leading-relaxed whitespace-pre-line text-foreground/85"
                                    >
                                        {formatDiffValue(entry.before)}
                                    </p>
                                </div>

                                {showThreeWayColumns && (
                                    <div className="flex flex-col gap-1 rounded-md border border-amber-500/40 bg-background p-3">
                                        <span className="text-[11px] font-medium text-amber-700 dark:text-amber-300">
                                            {t('moderation.diff.liveColumn')}
                                            {diff.latest_approved_version_number !==
                                                null &&
                                                ` (#${diff.latest_approved_version_number})`}
                                        </span>
                                        <p
                                            dir="auto"
                                            className="text-sm leading-relaxed whitespace-pre-line text-foreground"
                                        >
                                            {formatDiffValue(
                                                entry.current_live,
                                            )}
                                        </p>
                                    </div>
                                )}

                                <div
                                    className={cn(
                                        'flex flex-col gap-1 rounded-md border bg-background p-3',
                                        entry.changed
                                            ? 'border-emerald-500/45'
                                            : 'border-border/70',
                                    )}
                                >
                                    <span className="text-[11px] font-medium text-foreground">
                                        {t('moderation.diff.proposedColumn')} (#
                                        {diff.version_number})
                                    </span>
                                    <p
                                        dir="auto"
                                        className="text-sm leading-relaxed whitespace-pre-line text-foreground"
                                    >
                                        {formatDiffValue(entry.after)}
                                    </p>
                                </div>
                            </div>
                        </article>
                    ))}
                </div>
            </div>
        </section>
    );
}
