import { Head, Link, router, setLayoutProps, usePage } from '@inertiajs/react';
import {
    CheckCircle2,
    ExternalLink,
    GitCompareArrows,
    HelpCircle,
    MessageSquareText,
    PlusCircle,
    ShieldCheck,
    XCircle,
} from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Badge } from '@/shared/components/ui/badge/badge';
import { Button } from '@/shared/components/ui/button/button';
import { Input } from '@/shared/components/ui/input/input';
import { Label } from '@/shared/components/ui/label/label';
import { METHODOLOGY_TRANSLATION_KEYS } from '@/shared/lib/localization';
import { cn } from '@/shared/lib/utils';
import type { BreadcrumbItem } from '@/shared/types';
import {
    moderationRoutes,
    sendModerationRequest,
} from '../../api/moderation-api';
import type { ModerationQueuePageProps } from '../../types/moderation.types';

const STATUS_TABS = ['pending', 'approved', 'rejected'] as const;

const TRANSLATION_ENTITY_TYPES = [
    'question_translation',
    'answer_translation',
    'methodology_step_translation',
    'category_translation',
    'tag_translation',
] as const;

const ALL_ENTITY_TYPES = [
    'question',
    'question_translation',
    'answer',
    'answer_translation',
    'methodology_step',
    'methodology_step_translation',
    'comment',
    'category_translation',
    'tag_translation',
] as const;

type InitialRejectionTarget = {
    kind: 'question' | 'answer';
    id: number;
};

export default function ModerationQueuePage({
    versions,
    pendingQuestions,
    pendingAnswers,
    scope,
    availableTypes,
    filters,
}: ModerationQueuePageProps) {
    const { locale } = usePage().props;
    const { t } = useTranslation(['common', 'methodology']);

    const pageTitle = t('common:moderation.queueTitle');
    const activeStatus = filters.status || 'pending';
    const activeEntityType = filters.versionable_type ?? '';
    const activeLanguage = filters.language ?? '';

    const permittedEntityTypes =
        availableTypes && availableTypes.length > 0
            ? availableTypes
            : scope.canReviewContent
              ? [...ALL_ENTITY_TYPES]
              : scope.canReviewTranslations
                ? [...TRANSLATION_ENTITY_TYPES]
                : [];
    const languageOptions = locale?.available ?? [];

    const [busy, setBusy] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);
    const [rejectionTarget, setRejectionTarget] =
        useState<InitialRejectionTarget | null>(null);
    const [rejectCommentType, setRejectCommentType] = useState<
        'rejection' | 'change_request'
    >('rejection');
    const [rejectBody, setRejectBody] = useState('');

    const [addStepAnswerId, setAddStepAnswerId] = useState<number | null>(null);
    const [stepMethodologyType, setStepMethodologyType] = useState<number>(1);
    const [stepName, setStepName] = useState('');
    const [stepDescription, setStepDescription] = useState('');

    async function runInitialModeration(
        action: () => Promise<void>,
    ): Promise<void> {
        setBusy(true);
        setErrorMessage(null);

        try {
            await action();
            setRejectionTarget(null);
            setRejectBody('');
            setAddStepAnswerId(null);
            setStepName('');
            setStepDescription('');
            router.reload();
        } catch (error: unknown) {
            const message =
                error instanceof Error ? error.message : 'Request failed';
            setErrorMessage(message);
        } finally {
            setBusy(false);
        }
    }

    function toggleRejectionForm(
        kind: 'question' | 'answer',
        id: number,
    ): void {
        if (rejectionTarget?.kind === kind && rejectionTarget.id === id) {
            setRejectionTarget(null);
            setRejectBody('');
            return;
        }

        setRejectionTarget({ kind, id });
        setAddStepAnswerId(null);
        setRejectCommentType('rejection');
        setRejectBody('');
    }

    function toggleAddStepForm(answerId: number): void {
        if (addStepAnswerId === answerId) {
            setAddStepAnswerId(null);
            setStepName('');
            setStepDescription('');
            return;
        }

        setRejectionTarget(null);
        setAddStepAnswerId(answerId);
        setStepMethodologyType(1);
        setStepName('');
        setStepDescription('');
    }

    function handleAttachStepAndApproveSubmit(
        event: FormEvent<HTMLFormElement>,
        answerId: number,
    ): void {
        event.preventDefault();

        void runInitialModeration(() =>
            sendModerationRequest(
                moderationRoutes.approveInitialAnswer(answerId),
                {
                    steps: [
                        {
                            step_order: 1,
                            methodology_type: stepMethodologyType,
                            name: stepName.trim(),
                            description: stepDescription.trim(),
                        },
                    ],
                },
            ),
        );
    }

    function handleRejectQuestionSubmit(
        event: FormEvent<HTMLFormElement>,
        questionId: number,
    ): void {
        event.preventDefault();

        void runInitialModeration(() =>
            sendModerationRequest(
                moderationRoutes.rejectInitialQuestion(questionId),
                {
                    comment_type: rejectCommentType,
                    body: rejectBody.trim(),
                },
            ),
        );
    }

    function handleRejectAnswerSubmit(
        event: FormEvent<HTMLFormElement>,
        answerId: number,
    ): void {
        event.preventDefault();

        void runInitialModeration(() =>
            sendModerationRequest(
                moderationRoutes.rejectInitialAnswer(answerId),
                {
                    comment_type: rejectCommentType,
                    body: rejectBody.trim(),
                },
            ),
        );
    }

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

                    <div className="flex flex-wrap items-center gap-3">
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
                                        versionable_type:
                                            filters.versionable_type,
                                        language: filters.language,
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

                        {permittedEntityTypes.length > 0 && (
                            <select
                                aria-label={t(
                                    'moderation.filters.entityTypeLabel',
                                )}
                                value={activeEntityType}
                                onChange={(event) =>
                                    router.visit(
                                        moderationRoutes.queueUrl({
                                            status: activeStatus,
                                            versionable_type:
                                                event.target.value || null,
                                            language: filters.language,
                                        }),
                                    )
                                }
                                className="flex h-8 rounded-full border border-border bg-card px-3 py-1 text-xs font-medium text-foreground"
                                data-test="moderation-type-filter"
                            >
                                <option value="">
                                    {t('moderation.filters.allEntityTypes')}
                                </option>
                                {permittedEntityTypes.map((entityType) => (
                                    <option key={entityType} value={entityType}>
                                        {t(
                                            `versions.entityTypes.${entityType}`,
                                            {
                                                defaultValue: entityType,
                                            },
                                        )}
                                    </option>
                                ))}
                            </select>
                        )}

                        {languageOptions.length > 0 && (
                            <select
                                aria-label={t(
                                    'moderation.filters.languageLabel',
                                )}
                                value={activeLanguage}
                                onChange={(event) =>
                                    router.visit(
                                        moderationRoutes.queueUrl({
                                            status: activeStatus,
                                            versionable_type:
                                                filters.versionable_type,
                                            language:
                                                event.target.value || null,
                                        }),
                                    )
                                }
                                className="flex h-8 rounded-full border border-border bg-card px-3 py-1 text-xs font-medium text-foreground"
                                data-test="moderation-language-filter"
                            >
                                <option value="">
                                    {t('moderation.filters.allLanguages')}
                                </option>
                                {languageOptions.map((languageOption) => (
                                    <option
                                        key={languageOption.code}
                                        value={languageOption.code}
                                    >
                                        {languageOption.name} (
                                        {languageOption.code.toUpperCase()})
                                    </option>
                                ))}
                            </select>
                        )}
                    </div>
                </header>

                {errorMessage && (
                    <div
                        role="alert"
                        className="rounded-xl border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive"
                        data-test="moderation-action-error"
                    >
                        {errorMessage}
                    </div>
                )}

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
                                            language: filters.language,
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
                                            language: filters.language,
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
                                        {pendingQuestions.map((question) => {
                                            const isRejectOpen =
                                                rejectionTarget?.kind ===
                                                    'question' &&
                                                rejectionTarget.id ===
                                                    question.id;

                                            return (
                                                <li
                                                    key={question.id}
                                                    className="flex flex-col gap-2.5 rounded-lg border border-border/70 bg-muted/20 p-3 text-xs"
                                                    data-test={`pending-question-card-${question.id}`}
                                                >
                                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                                        <div className="flex flex-col gap-1">
                                                            <div className="flex flex-wrap items-center gap-1.5">
                                                                <span
                                                                    dir="auto"
                                                                    className="font-semibold text-foreground"
                                                                >
                                                                    {question.title ??
                                                                        `#${question.id}`}
                                                                </span>
                                                                {question.language_code && (
                                                                    <Badge
                                                                        variant="outline"
                                                                        className="text-[10px]"
                                                                    >
                                                                        {question.language_code.toUpperCase()}
                                                                    </Badge>
                                                                )}
                                                            </div>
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
                                                        </div>

                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            asChild
                                                            className="h-7 gap-1 px-2 text-xs"
                                                            data-test={`view-pending-question-${question.id}`}
                                                        >
                                                            <Link
                                                                href={moderationRoutes.showQuestion.url(
                                                                    question.id,
                                                                )}
                                                            >
                                                                <ExternalLink
                                                                    className="size-3"
                                                                    aria-hidden="true"
                                                                />
                                                                <span>
                                                                    {t(
                                                                        'moderation.initialActions.viewQuestionButton',
                                                                    )}
                                                                </span>
                                                            </Link>
                                                        </Button>
                                                    </div>

                                                    <div className="flex flex-wrap items-center gap-2 pt-1">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            disabled={busy}
                                                            className="h-7 gap-1 px-2.5 text-xs"
                                                            onClick={() =>
                                                                void runInitialModeration(
                                                                    () =>
                                                                        sendModerationRequest(
                                                                            moderationRoutes.approveInitialQuestion(
                                                                                question.id,
                                                                            ),
                                                                        ),
                                                                )
                                                            }
                                                            data-test={`approve-initial-question-${question.id}`}
                                                        >
                                                            <CheckCircle2
                                                                className="size-3.5"
                                                                aria-hidden="true"
                                                            />
                                                            <span>
                                                                {t(
                                                                    'moderation.initialActions.approveButton',
                                                                )}
                                                            </span>
                                                        </Button>

                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            disabled={busy}
                                                            className="h-7 gap-1 px-2.5 text-xs"
                                                            onClick={() =>
                                                                toggleRejectionForm(
                                                                    'question',
                                                                    question.id,
                                                                )
                                                            }
                                                            data-test={`toggle-reject-initial-question-${question.id}`}
                                                        >
                                                            <XCircle
                                                                className="size-3.5"
                                                                aria-hidden="true"
                                                            />
                                                            <span>
                                                                {isRejectOpen
                                                                    ? t(
                                                                          'moderation.initialActions.cancelButton',
                                                                      )
                                                                    : t(
                                                                          'moderation.initialActions.rejectToggleButton',
                                                                      )}
                                                            </span>
                                                        </Button>
                                                    </div>

                                                    {isRejectOpen && (
                                                        <form
                                                            onSubmit={(event) =>
                                                                handleRejectQuestionSubmit(
                                                                    event,
                                                                    question.id,
                                                                )
                                                            }
                                                            className="flex flex-col gap-2 rounded-md border border-border bg-card p-3"
                                                            data-test={`reject-initial-question-form-${question.id}`}
                                                        >
                                                            <div className="flex flex-col gap-1">
                                                                <Label
                                                                    htmlFor={`reject-question-type-${question.id}`}
                                                                    className="text-xs"
                                                                >
                                                                    {t(
                                                                        'moderation.decisions.commentTypeLabel',
                                                                    )}
                                                                </Label>
                                                                <select
                                                                    id={`reject-question-type-${question.id}`}
                                                                    value={
                                                                        rejectCommentType
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        setRejectCommentType(
                                                                            event
                                                                                .target
                                                                                .value as
                                                                                | 'rejection'
                                                                                | 'change_request',
                                                                        )
                                                                    }
                                                                    className="flex h-8 w-full rounded-md border border-input bg-transparent px-2.5 py-1 text-xs text-foreground"
                                                                >
                                                                    <option value="rejection">
                                                                        {t(
                                                                            'submissions.commentTypes.rejection',
                                                                        )}
                                                                    </option>
                                                                    <option value="change_request">
                                                                        {t(
                                                                            'submissions.commentTypes.change_request',
                                                                        )}
                                                                    </option>
                                                                </select>
                                                            </div>

                                                            <div className="flex flex-col gap-1">
                                                                <Label
                                                                    htmlFor={`reject-question-body-${question.id}`}
                                                                    className="text-xs"
                                                                >
                                                                    {t(
                                                                        'moderation.decisions.feedbackBodyLabel',
                                                                    )}
                                                                </Label>
                                                                <textarea
                                                                    id={`reject-question-body-${question.id}`}
                                                                    dir="auto"
                                                                    rows={3}
                                                                    minLength={
                                                                        10
                                                                    }
                                                                    required
                                                                    value={
                                                                        rejectBody
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        setRejectBody(
                                                                            event
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    placeholder={t(
                                                                        'moderation.decisions.feedbackPlaceholder',
                                                                    )}
                                                                    className="w-full rounded-md border border-input bg-transparent p-2 text-xs text-foreground"
                                                                />
                                                            </div>

                                                            <div className="flex justify-end">
                                                                <Button
                                                                    type="submit"
                                                                    variant="destructive"
                                                                    size="sm"
                                                                    disabled={
                                                                        busy ||
                                                                        rejectBody.trim()
                                                                            .length <
                                                                            10
                                                                    }
                                                                    className="h-7 px-3 text-xs"
                                                                >
                                                                    {t(
                                                                        'moderation.initialActions.confirmRejectButton',
                                                                    )}
                                                                </Button>
                                                            </div>
                                                        </form>
                                                    )}
                                                </li>
                                            );
                                        })}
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
                                        {pendingAnswers.map((answer) => {
                                            const isRejectOpen =
                                                rejectionTarget?.kind ===
                                                    'answer' &&
                                                rejectionTarget.id ===
                                                    answer.id;
                                            const isAddStepOpen =
                                                addStepAnswerId === answer.id;
                                            const missingSteps =
                                                answer.methodology_steps_count <
                                                1;

                                            return (
                                                <li
                                                    key={answer.id}
                                                    className="flex flex-col gap-2.5 rounded-lg border border-border/70 bg-muted/20 p-3 text-xs"
                                                    data-test={`pending-answer-card-${answer.id}`}
                                                >
                                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                                        <div className="flex flex-col gap-1">
                                                            <span
                                                                dir="auto"
                                                                className="font-semibold text-foreground"
                                                            >
                                                                {answer.short_answer ??
                                                                    `#${answer.id}`}
                                                            </span>
                                                            <div className="flex flex-wrap items-center gap-2 text-muted-foreground">
                                                                <span>
                                                                    {t(
                                                                        'submissions.stepsCount',
                                                                        {
                                                                            count: answer.methodology_steps_count,
                                                                        },
                                                                    )}
                                                                </span>
                                                                {answer.author_name && (
                                                                    <span>
                                                                        ·{' '}
                                                                        {t(
                                                                            'attribution.byAuthor',
                                                                            {
                                                                                name: answer.author_name,
                                                                            },
                                                                        )}
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </div>

                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            asChild
                                                            className="h-7 gap-1 px-2 text-xs"
                                                            data-test={`view-pending-answer-question-${answer.id}`}
                                                        >
                                                            <Link
                                                                href={moderationRoutes.showQuestion.url(
                                                                    answer.question_id,
                                                                )}
                                                            >
                                                                <ExternalLink
                                                                    className="size-3"
                                                                    aria-hidden="true"
                                                                />
                                                                <span>
                                                                    {t(
                                                                        'moderation.initialActions.viewQuestionButton',
                                                                    )}
                                                                </span>
                                                            </Link>
                                                        </Button>
                                                    </div>

                                                    {missingSteps && (
                                                        <p
                                                            className="rounded-md border border-amber-500/40 bg-amber-500/10 px-2.5 py-1.5 text-[11px] text-amber-700 dark:text-amber-300"
                                                            data-test={`pending-answer-missing-steps-${answer.id}`}
                                                        >
                                                            {t(
                                                                'moderation.initialActions.missingStepsGateNotice',
                                                            )}
                                                        </p>
                                                    )}

                                                    <div className="flex flex-wrap items-center gap-2 pt-1">
                                                        {!missingSteps ? (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                disabled={busy}
                                                                className="h-7 gap-1 px-2.5 text-xs"
                                                                onClick={() =>
                                                                    void runInitialModeration(
                                                                        () =>
                                                                            sendModerationRequest(
                                                                                moderationRoutes.approveInitialAnswer(
                                                                                    answer.id,
                                                                                ),
                                                                            ),
                                                                    )
                                                                }
                                                                data-test={`approve-initial-answer-${answer.id}`}
                                                            >
                                                                <CheckCircle2
                                                                    className="size-3.5"
                                                                    aria-hidden="true"
                                                                />
                                                                <span>
                                                                    {t(
                                                                        'moderation.initialActions.approveButton',
                                                                    )}
                                                                </span>
                                                            </Button>
                                                        ) : (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                disabled={busy}
                                                                className="h-7 gap-1 px-2.5 text-xs"
                                                                onClick={() =>
                                                                    toggleAddStepForm(
                                                                        answer.id,
                                                                    )
                                                                }
                                                                data-test={`toggle-add-step-initial-answer-${answer.id}`}
                                                            >
                                                                <PlusCircle
                                                                    className="size-3.5"
                                                                    aria-hidden="true"
                                                                />
                                                                <span>
                                                                    {isAddStepOpen
                                                                        ? t(
                                                                              'moderation.initialActions.cancelButton',
                                                                          )
                                                                        : t(
                                                                              'moderation.initialActions.addStepToggleButton',
                                                                          )}
                                                                </span>
                                                            </Button>
                                                        )}

                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            disabled={busy}
                                                            className="h-7 gap-1 px-2.5 text-xs"
                                                            onClick={() =>
                                                                toggleRejectionForm(
                                                                    'answer',
                                                                    answer.id,
                                                                )
                                                            }
                                                            data-test={`toggle-reject-initial-answer-${answer.id}`}
                                                        >
                                                            <XCircle
                                                                className="size-3.5"
                                                                aria-hidden="true"
                                                            />
                                                            <span>
                                                                {isRejectOpen
                                                                    ? t(
                                                                          'moderation.initialActions.cancelButton',
                                                                      )
                                                                    : t(
                                                                          'moderation.initialActions.rejectToggleButton',
                                                                      )}
                                                            </span>
                                                        </Button>
                                                    </div>

                                                    {isAddStepOpen && (
                                                        <form
                                                            onSubmit={(event) =>
                                                                handleAttachStepAndApproveSubmit(
                                                                    event,
                                                                    answer.id,
                                                                )
                                                            }
                                                            className="flex flex-col gap-2.5 rounded-md border border-border bg-card p-3"
                                                            data-test={`add-step-initial-answer-form-${answer.id}`}
                                                        >
                                                            <div className="flex flex-col gap-1">
                                                                <Label
                                                                    htmlFor={`add-step-type-${answer.id}`}
                                                                    className="text-xs"
                                                                >
                                                                    {t(
                                                                        'moderation.initialActions.stepMethodologyLabel',
                                                                    )}
                                                                </Label>
                                                                <select
                                                                    id={`add-step-type-${answer.id}`}
                                                                    value={
                                                                        stepMethodologyType
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        setStepMethodologyType(
                                                                            Number(
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                            ),
                                                                        )
                                                                    }
                                                                    className="flex h-8 w-full rounded-md border border-input bg-transparent px-2.5 py-1 text-xs text-foreground"
                                                                >
                                                                    {METHODOLOGY_TRANSLATION_KEYS.map(
                                                                        (
                                                                            key,
                                                                            index,
                                                                        ) => (
                                                                            <option
                                                                                key={
                                                                                    key
                                                                                }
                                                                                value={
                                                                                    index +
                                                                                    1
                                                                                }
                                                                            >
                                                                                {index +
                                                                                    1}
                                                                                .{' '}
                                                                                {t(
                                                                                    `methodology:${key}.label`,
                                                                                    {
                                                                                        defaultValue:
                                                                                            key,
                                                                                    },
                                                                                )}
                                                                            </option>
                                                                        ),
                                                                    )}
                                                                </select>
                                                            </div>

                                                            <div className="flex flex-col gap-1">
                                                                <Label
                                                                    htmlFor={`add-step-name-${answer.id}`}
                                                                    className="text-xs"
                                                                >
                                                                    {t(
                                                                        'moderation.initialActions.stepNameLabel',
                                                                    )}
                                                                </Label>
                                                                <Input
                                                                    id={`add-step-name-${answer.id}`}
                                                                    type="text"
                                                                    dir="auto"
                                                                    required
                                                                    maxLength={
                                                                        255
                                                                    }
                                                                    value={
                                                                        stepName
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        setStepName(
                                                                            event
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    placeholder={t(
                                                                        'moderation.initialActions.stepNamePlaceholder',
                                                                    )}
                                                                    className="h-8 text-xs"
                                                                />
                                                            </div>

                                                            <div className="flex flex-col gap-1">
                                                                <Label
                                                                    htmlFor={`add-step-description-${answer.id}`}
                                                                    className="text-xs"
                                                                >
                                                                    {t(
                                                                        'moderation.initialActions.stepDescriptionLabel',
                                                                    )}
                                                                </Label>
                                                                <textarea
                                                                    id={`add-step-description-${answer.id}`}
                                                                    dir="auto"
                                                                    rows={3}
                                                                    required
                                                                    value={
                                                                        stepDescription
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        setStepDescription(
                                                                            event
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    placeholder={t(
                                                                        'moderation.initialActions.stepDescriptionPlaceholder',
                                                                    )}
                                                                    className="w-full rounded-md border border-input bg-transparent p-2 text-xs text-foreground"
                                                                />
                                                            </div>

                                                            <div className="flex justify-end">
                                                                <Button
                                                                    type="submit"
                                                                    size="sm"
                                                                    disabled={
                                                                        busy ||
                                                                        stepName.trim() ===
                                                                            '' ||
                                                                        stepDescription.trim() ===
                                                                            ''
                                                                    }
                                                                    className="h-7 px-3 text-xs"
                                                                    data-test={`confirm-add-step-approve-${answer.id}`}
                                                                >
                                                                    {t(
                                                                        'moderation.initialActions.confirmAddStepApproveButton',
                                                                    )}
                                                                </Button>
                                                            </div>
                                                        </form>
                                                    )}

                                                    {isRejectOpen && (
                                                        <form
                                                            onSubmit={(event) =>
                                                                handleRejectAnswerSubmit(
                                                                    event,
                                                                    answer.id,
                                                                )
                                                            }
                                                            className="flex flex-col gap-2 rounded-md border border-border bg-card p-3"
                                                            data-test={`reject-initial-answer-form-${answer.id}`}
                                                        >
                                                            <div className="flex flex-col gap-1">
                                                                <Label
                                                                    htmlFor={`reject-answer-type-${answer.id}`}
                                                                    className="text-xs"
                                                                >
                                                                    {t(
                                                                        'moderation.decisions.commentTypeLabel',
                                                                    )}
                                                                </Label>
                                                                <select
                                                                    id={`reject-answer-type-${answer.id}`}
                                                                    value={
                                                                        rejectCommentType
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        setRejectCommentType(
                                                                            event
                                                                                .target
                                                                                .value as
                                                                                | 'rejection'
                                                                                | 'change_request',
                                                                        )
                                                                    }
                                                                    className="flex h-8 w-full rounded-md border border-input bg-transparent px-2.5 py-1 text-xs text-foreground"
                                                                >
                                                                    <option value="rejection">
                                                                        {t(
                                                                            'submissions.commentTypes.rejection',
                                                                        )}
                                                                    </option>
                                                                    <option value="change_request">
                                                                        {t(
                                                                            'submissions.commentTypes.change_request',
                                                                        )}
                                                                    </option>
                                                                </select>
                                                            </div>

                                                            <div className="flex flex-col gap-1">
                                                                <Label
                                                                    htmlFor={`reject-answer-body-${answer.id}`}
                                                                    className="text-xs"
                                                                >
                                                                    {t(
                                                                        'moderation.decisions.feedbackBodyLabel',
                                                                    )}
                                                                </Label>
                                                                <textarea
                                                                    id={`reject-answer-body-${answer.id}`}
                                                                    dir="auto"
                                                                    rows={3}
                                                                    minLength={
                                                                        10
                                                                    }
                                                                    required
                                                                    value={
                                                                        rejectBody
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        setRejectBody(
                                                                            event
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    placeholder={t(
                                                                        'moderation.decisions.feedbackPlaceholder',
                                                                    )}
                                                                    className="w-full rounded-md border border-input bg-transparent p-2 text-xs text-foreground"
                                                                />
                                                            </div>

                                                            <div className="flex justify-end">
                                                                <Button
                                                                    type="submit"
                                                                    variant="destructive"
                                                                    size="sm"
                                                                    disabled={
                                                                        busy ||
                                                                        rejectBody.trim()
                                                                            .length <
                                                                            10
                                                                    }
                                                                    className="h-7 px-3 text-xs"
                                                                >
                                                                    {t(
                                                                        'moderation.initialActions.confirmRejectButton',
                                                                    )}
                                                                </Button>
                                                            </div>
                                                        </form>
                                                    )}
                                                </li>
                                            );
                                        })}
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
