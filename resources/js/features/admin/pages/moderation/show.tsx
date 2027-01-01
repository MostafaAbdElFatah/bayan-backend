import {
    Form,
    Head,
    Link,
    setLayoutProps,
    useForm,
    usePage,
} from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    CheckCircle2,
    GitMerge,
    MessageSquarePlus,
    XCircle,
} from 'lucide-react';
import { type FormEvent, useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/shared/components/feedback/input-error';
import { Badge } from '@/shared/components/ui/badge/badge';
import { Button } from '@/shared/components/ui/button/button';
import { Input } from '@/shared/components/ui/input/input';
import { Label } from '@/shared/components/ui/label/label';
import { DEFAULT_LOCALE, getLocaleDirection } from '@/shared/lib/localization';
import type { BreadcrumbItem } from '@/shared/types';
import { moderationRoutes } from '../../api/moderation-api';
import { SideBySideSnapshotDiff } from '../../components/moderation/side-by-side-snapshot-diff';
import type {
    ModerationStudioShowPageProps,
    VersionDiffPayload,
} from '../../types/moderation.types';

type MergeSnapshotValue =
    | string
    | number
    | boolean
    | null
    | number[]
    | string[];

type MergeResolveFormData = {
    snapshot: Record<string, MergeSnapshotValue>;
    comment_type: 'change_request' | 'rejection';
    body: string;
};

function normalizeMergeSnapshotValue(value: unknown): MergeSnapshotValue {
    if (
        value === null ||
        typeof value === 'string' ||
        typeof value === 'number' ||
        typeof value === 'boolean'
    ) {
        return value;
    }

    if (Array.isArray(value)) {
        if (
            value.every((entry): entry is number => typeof entry === 'number')
        ) {
            return value;
        }

        return value.map((entry) =>
            typeof entry === 'string' || typeof entry === 'number'
                ? `${entry}`
                : JSON.stringify(entry),
        );
    }

    return JSON.stringify(value) ?? '';
}

function buildInitialMergedSnapshot(
    diff: VersionDiffPayload,
): Record<string, MergeSnapshotValue> {
    const rawMerged: Record<string, unknown> = {
        ...diff.latest_approved_snapshot,
        ...diff.proposed_snapshot,
    };

    const normalized: Record<string, MergeSnapshotValue> = {};

    for (const [key, value] of Object.entries(rawMerged)) {
        normalized[key] = normalizeMergeSnapshotValue(value);
    }

    return normalized;
}

function ManualMergeResolveForm({ diff }: { diff: VersionDiffPayload }) {
    const { t } = useTranslation('common');

    const form = useForm<MergeResolveFormData>({
        snapshot: buildInitialMergedSnapshot(diff),
        comment_type: 'change_request',
        body: '',
    });

    const errors = form.errors as Record<string, string | undefined>;
    const editableStringEntries = Object.entries(form.data.snapshot).filter(
        ([fieldKey, fieldValue]) =>
            fieldKey !== 'language_id' &&
            (typeof fieldValue === 'string' || fieldValue === null),
    );

    const handleFieldChange = (fieldKey: string, nextValue: string) => {
        form.setData('snapshot', {
            ...form.data.snapshot,
            [fieldKey]: nextValue,
        });
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(moderationRoutes.mergeResolve.url(diff.version_id), {
            preserveScroll: true,
        });
    };

    return (
        <section
            className="flex flex-col gap-4 rounded-xl border border-amber-500/45 bg-card p-5"
            data-test="manual-merge-resolve-section"
        >
            <div className="flex items-start gap-2.5">
                <GitMerge
                    className="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400"
                    aria-hidden="true"
                />
                <div className="flex flex-col gap-1">
                    <h2 className="text-base font-semibold text-foreground">
                        {t('moderation.decisions.mergeHeading')}
                    </h2>
                    <p className="text-xs leading-relaxed text-muted-foreground">
                        {t('moderation.decisions.mergeDescription')}
                    </p>
                </div>
            </div>

            <form
                onSubmit={handleSubmit}
                className="flex flex-col gap-4"
                data-test="merge-resolve-form"
            >
                {editableStringEntries.map(([fieldKey, fieldValue]) => (
                    <div key={fieldKey} className="grid gap-1.5">
                        <Label htmlFor={`merge-field-${fieldKey}`}>
                            {t(`versions.fields.${fieldKey}`, {
                                defaultValue: fieldKey,
                            })}
                        </Label>
                        {fieldKey === 'title' || fieldKey === 'name' ? (
                            <Input
                                id={`merge-field-${fieldKey}`}
                                type="text"
                                dir="auto"
                                value={
                                    typeof fieldValue === 'string'
                                        ? fieldValue
                                        : ''
                                }
                                onChange={(event) =>
                                    handleFieldChange(
                                        fieldKey,
                                        event.target.value,
                                    )
                                }
                                data-test={`merge-input-${fieldKey}`}
                            />
                        ) : (
                            <textarea
                                id={`merge-field-${fieldKey}`}
                                rows={4}
                                dir="auto"
                                value={
                                    typeof fieldValue === 'string'
                                        ? fieldValue
                                        : ''
                                }
                                onChange={(event) =>
                                    handleFieldChange(
                                        fieldKey,
                                        event.target.value,
                                    )
                                }
                                className="flex min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm leading-relaxed text-foreground shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                data-test={`merge-textarea-${fieldKey}`}
                            />
                        )}
                        <InputError message={errors[`snapshot.${fieldKey}`]} />
                    </div>
                ))}

                <div className="grid gap-1.5">
                    <Label htmlFor="merge-explanatory-body">
                        {t('moderation.decisions.mergeNoteLabel')}
                    </Label>
                    <textarea
                        id="merge-explanatory-body"
                        required
                        minLength={10}
                        rows={3}
                        dir="auto"
                        value={form.data.body}
                        onChange={(event) =>
                            form.setData('body', event.target.value)
                        }
                        placeholder={t(
                            'moderation.decisions.feedbackPlaceholder',
                        )}
                        className="flex min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm leading-relaxed text-foreground shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                        data-test="merge-note-textarea"
                    />
                    <InputError message={errors.body} />
                </div>

                <div className="flex justify-end">
                    <Button
                        type="submit"
                        disabled={form.processing}
                        data-test="submit-merge-resolve-button"
                    >
                        {t('moderation.decisions.mergeButton')}
                    </Button>
                </div>
            </form>
        </section>
    );
}

export default function ModerationStudioShowPage({
    diff,
}: ModerationStudioShowPageProps) {
    const { locale } = usePage().props;
    const { t, i18n: activeI18n } = useTranslation('common');

    const activeCode =
        locale?.active.code ?? activeI18n.resolvedLanguage ?? DEFAULT_LOCALE;
    const activeDirection = getLocaleDirection(
        activeCode,
        locale?.active.direction,
    );
    const BackIcon = activeDirection === 'rtl' ? ArrowRight : ArrowLeft;

    const entityLabel = t(`versions.entityTypes.${diff.versionable_type}`, {
        defaultValue: diff.versionable_type,
    });
    const studioTitle = `${t('moderation.studioTitle')} — ${entityLabel} #${diff.versionable_id} (v${diff.version_number})`;

    useEffect(() => {
        setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
            breadcrumbs: [
                {
                    title: t('moderation.queueTitle'),
                    href: moderationRoutes.index(),
                },
                {
                    title: `${entityLabel} #${diff.versionable_id} · v${diff.version_number}`,
                    href: moderationRoutes.show(diff.version_id),
                },
            ],
        });
    }, [
        diff.version_id,
        diff.version_number,
        diff.versionable_id,
        entityLabel,
        t,
    ]);

    const isPending = diff.status === 'pending';
    const isAnswerBlocked =
        diff.answer_publishability !== null &&
        !diff.answer_publishability.is_publishable;
    const canApproveDirectly =
        isPending &&
        !diff.is_target_deleted &&
        !diff.has_base_conflict &&
        !isAnswerBlocked;

    return (
        <>
            <Head title={studioTitle} />

            <div className="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-8 sm:px-6 lg:px-8">
                <div>
                    <Button variant="ghost" size="sm" className="-ms-2" asChild>
                        <Link href={moderationRoutes.index()}>
                            <BackIcon className="size-4" aria-hidden="true" />
                            <span>{t('moderation.backToQueue')}</span>
                        </Link>
                    </Button>
                </div>

                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex flex-col gap-1.5">
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="secondary">{entityLabel}</Badge>
                            <span className="text-xs text-muted-foreground">
                                #{diff.versionable_id}
                            </span>
                            <Badge variant="outline">
                                {t('versions.versionNumber', {
                                    number: diff.version_number,
                                })}
                            </Badge>
                            <Badge variant="outline">
                                {t(`submissions.statuses.${diff.status}`)}
                            </Badge>
                        </div>
                        <h1 className="text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
                            {t('moderation.studioTitle')}
                        </h1>
                    </div>

                    <div className="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                        {diff.submitter && (
                            <span>
                                {t('versions.submittedBy', {
                                    name: diff.submitter.name,
                                })}
                            </span>
                        )}
                        {diff.reviewer && (
                            <span>
                                {t('versions.reviewedBy', {
                                    name: diff.reviewer.name,
                                })}
                            </span>
                        )}
                    </div>
                </header>

                {/* Reusable RTL/LTR-Aware Side-by-Side Diff Component (T121) */}
                <SideBySideSnapshotDiff diff={diff} />

                {/* Editorial Approval, Conflict Merge-Resolve, and Commented Rejection Controls */}
                {isPending && !diff.is_target_deleted && (
                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        {canApproveDirectly ? (
                            <section
                                className="flex flex-col justify-between gap-4 rounded-xl border border-emerald-500/35 bg-card p-5"
                                data-test="direct-approve-version-section"
                            >
                                <div className="flex items-start gap-2.5">
                                    <CheckCircle2
                                        className="mt-0.5 size-4 shrink-0 text-emerald-600 dark:text-emerald-400"
                                        aria-hidden="true"
                                    />
                                    <div className="flex flex-col gap-1">
                                        <h2 className="text-base font-semibold text-foreground">
                                            {t(
                                                'moderation.decisions.approveHeading',
                                            )}
                                        </h2>
                                        <p className="text-xs leading-relaxed text-muted-foreground">
                                            {t(
                                                'moderation.decisions.approveDescription',
                                            )}
                                        </p>
                                    </div>
                                </div>

                                <Form
                                    {...moderationRoutes.approveForm(
                                        diff.version_id,
                                    )}
                                >
                                    {({ processing }) => (
                                        <div className="flex justify-end">
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                                data-test="approve-version-submit-button"
                                            >
                                                {processing
                                                    ? t(
                                                          'moderation.decisions.approvingButton',
                                                      )
                                                    : t(
                                                          'moderation.decisions.approveButton',
                                                      )}
                                            </Button>
                                        </div>
                                    )}
                                </Form>
                            </section>
                        ) : diff.has_base_conflict ? (
                            <ManualMergeResolveForm diff={diff} />
                        ) : null}

                        <section
                            className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5"
                            data-test="reject-version-section"
                        >
                            <div className="flex items-center gap-2">
                                <XCircle
                                    className="size-4 text-destructive"
                                    aria-hidden="true"
                                />
                                <h2 className="text-base font-semibold text-foreground">
                                    {t('moderation.decisions.rejectHeading')}
                                </h2>
                            </div>

                            <Form
                                {...moderationRoutes.rejectForm(
                                    diff.version_id,
                                )}
                                className="flex flex-col gap-4"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <div className="grid gap-1.5">
                                            <Label htmlFor="reject-comment-type">
                                                {t(
                                                    'moderation.decisions.commentTypeLabel',
                                                )}
                                            </Label>
                                            <select
                                                id="reject-comment-type"
                                                name="comment_type"
                                                defaultValue="change_request"
                                                className="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm text-foreground shadow-xs focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                                                data-test="reject-comment-type-select"
                                            >
                                                <option value="change_request">
                                                    {t(
                                                        'submissions.commentTypes.change_request',
                                                    )}
                                                </option>
                                                <option value="rejection">
                                                    {t(
                                                        'submissions.commentTypes.rejection',
                                                    )}
                                                </option>
                                            </select>
                                            <InputError
                                                message={errors.comment_type}
                                            />
                                        </div>

                                        <div className="grid gap-1.5">
                                            <Label htmlFor="reject-feedback-body">
                                                {t(
                                                    'moderation.decisions.feedbackBodyLabel',
                                                )}
                                            </Label>
                                            <textarea
                                                id="reject-feedback-body"
                                                name="body"
                                                required
                                                minLength={10}
                                                rows={3}
                                                dir="auto"
                                                placeholder={t(
                                                    'moderation.decisions.feedbackPlaceholder',
                                                )}
                                                className="flex min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm leading-relaxed text-foreground shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                                data-test="reject-feedback-textarea"
                                            />
                                            <InputError message={errors.body} />
                                        </div>

                                        <div className="flex justify-end">
                                            <Button
                                                type="submit"
                                                variant="destructive"
                                                disabled={processing}
                                                data-test="reject-version-submit-button"
                                            >
                                                {t(
                                                    'moderation.decisions.rejectButton',
                                                )}
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </Form>
                        </section>
                    </div>
                )}

                {/* Editorial Review Comments Thread & General Comment Composer */}
                <section
                    className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5"
                    data-test="moderation-comments-section"
                >
                    <div className="flex items-center gap-2">
                        <MessageSquarePlus
                            className="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <h2 className="text-base font-semibold text-foreground">
                            {t('submissions.feedbackHeading')} (
                            {diff.comments.length})
                        </h2>
                    </div>

                    {diff.comments.length > 0 && (
                        <ul
                            className="flex flex-col gap-3"
                            data-test="studio-version-comments-list"
                        >
                            {diff.comments.map((comment) => (
                                <li
                                    key={comment.id}
                                    className="flex flex-col gap-1 rounded-lg border border-border/70 bg-muted/20 p-3.5 text-xs"
                                >
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Badge
                                            variant="outline"
                                            className="text-[10px]"
                                        >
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
                    )}

                    <Form
                        {...moderationRoutes.storeCommentForm(diff.version_id)}
                        resetOnSuccess
                        className="flex flex-col gap-3 border-t border-border pt-4"
                    >
                        {({ errors, processing }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="comment_type"
                                    value="general"
                                />
                                <div className="grid gap-1.5">
                                    <Label htmlFor="general-version-comment-body">
                                        {t(
                                            'moderation.decisions.commentComposerHeading',
                                        )}
                                    </Label>
                                    <textarea
                                        id="general-version-comment-body"
                                        name="body"
                                        required
                                        minLength={3}
                                        rows={2}
                                        dir="auto"
                                        className="flex min-h-16 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm leading-relaxed text-foreground shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                        data-test="general-version-comment-textarea"
                                    />
                                    <InputError message={errors.body} />
                                </div>
                                <div className="flex justify-end">
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        size="sm"
                                        disabled={processing}
                                        data-test="post-version-comment-button"
                                    >
                                        {t(
                                            'moderation.decisions.addCommentButton',
                                        )}
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </section>
            </div>
        </>
    );
}
