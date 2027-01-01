import { Form, Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    BookMarked,
    History,
    Link2,
    PenLine,
    Trash2,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    SuggestVersionProposalDrawer,
    type VersionProposalTarget,
    versionsRoutes,
} from '@/features/versions';
import { Badge } from '@/shared/components/ui/badge/badge';
import { Button } from '@/shared/components/ui/button/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/shared/components/ui/dialog/dialog';
import { Skeleton } from '@/shared/components/ui/skeleton/skeleton';
import {
    DEFAULT_LOCALE,
    getLocaleDirection,
    type LocaleDirection,
    resolveLocaleDisplayName,
} from '@/shared/lib/localization';
import { cn } from '@/shared/lib/utils';
import type { BreadcrumbItem, SharedLanguage } from '@/shared/types';
import { questionsRoutes } from '../api/questions-api';
import { AnswerComposer } from '../components/answer-composer';
import { FallbackTranslationBanner } from '../components/fallback-translation-banner';
import { MethodologyStepsTimeline } from '../components/methodology-steps-timeline';
import { QuestionCommentsSection } from '../components/question-comments-section';
import type {
    PublishedAnswerItem,
    QuestionShowPageProps,
} from '../types/question.types';

type AnswerTierMode = 'short' | 'detailed';

function AnswerTierArticle({
    answer,
    localeCode,
    defaultDirection,
    availableLanguages,
    canModerateAnswers,
    canOpenProposalDrawer,
    onOpenProposal,
}: {
    answer: PublishedAnswerItem;
    localeCode: string;
    defaultDirection: LocaleDirection;
    availableLanguages?: readonly SharedLanguage[];
    canModerateAnswers: boolean;
    canOpenProposalDrawer: boolean;
    onOpenProposal: (answer: PublishedAnswerItem) => void;
}) {
    const [activeTier, setActiveTier] = useState<AnswerTierMode>('short');
    const { t } = useTranslation(['answers', 'common']);
    const translation = answer.translation;
    const answerLang = translation?.language?.code ?? localeCode;
    const answerDir = getLocaleDirection(
        answerLang,
        translation?.language?.direction ?? defaultDirection,
    );
    const shortTabId = `answer-${answer.id}-tab-short`;
    const detailedTabId = `answer-${answer.id}-tab-detailed`;
    const panelId = `answer-${answer.id}-tier-panel`;
    const citations = translation?.citation_anchors ?? [];
    const shortTabLabel = t('answers:tabs.short');
    const detailedTabLabel = t('answers:tabs.detailed');

    return (
        <article
            className="flex flex-col gap-5 rounded-xl border border-border bg-card p-6"
            data-test={`published-answer-${answer.id}`}
        >
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-4">
                <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                    {answer.author && (
                        <span className="font-medium text-foreground">
                            {t('common:attribution.byAuthor', {
                                name: answer.author.name,
                            })}
                        </span>
                    )}
                    {translation?.language && (
                        <Badge
                            variant="secondary"
                            className="text-[11px] font-medium"
                            lang={translation.language.code}
                            dir={getLocaleDirection(
                                translation.language.code,
                                translation.language.direction,
                            )}
                        >
                            {resolveLocaleDisplayName(
                                translation.language.code,
                                availableLanguages,
                            )}
                        </Badge>
                    )}
                </div>

                {/* Dual-tier Short / Detailed Answer Tabs */}
                <div className="flex flex-wrap items-center gap-2">
                    <div
                        role="tablist"
                        aria-label={t('answers:tabs.ariaLabel', {
                            short: shortTabLabel,
                            detailed: detailedTabLabel,
                        })}
                        className="inline-flex rounded-lg border border-border bg-muted/50 p-1"
                    >
                        <button
                            id={shortTabId}
                            type="button"
                            role="tab"
                            aria-selected={activeTier === 'short'}
                            aria-controls={panelId}
                            onClick={() => setActiveTier('short')}
                            className={cn(
                                'rounded-md px-3 py-1.5 text-xs font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                activeTier === 'short'
                                    ? 'bg-background text-foreground shadow-xs'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                            data-test={`answer-${answer.id}-short-tab`}
                        >
                            {shortTabLabel}
                        </button>
                        <button
                            id={detailedTabId}
                            type="button"
                            role="tab"
                            aria-selected={activeTier === 'detailed'}
                            aria-controls={panelId}
                            onClick={() => setActiveTier('detailed')}
                            className={cn(
                                'rounded-md px-3 py-1.5 text-xs font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                activeTier === 'detailed'
                                    ? 'bg-background text-foreground shadow-xs'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                            data-test={`answer-${answer.id}-detailed-tab`}
                        >
                            {detailedTabLabel}
                        </button>
                    </div>

                    {translation && (
                        <Button
                            variant="ghost"
                            size="sm"
                            asChild
                            className="h-8 gap-1 px-2 text-xs text-muted-foreground hover:text-foreground"
                            data-test={`answer-${answer.id}-history-link`}
                        >
                            <Link
                                href={versionsRoutes.historyUrl(
                                    'answer_translation',
                                    translation.id,
                                    localeCode,
                                )}
                            >
                                <History
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                                <span>
                                    {t('common:versions.actions.viewHistory')}
                                </span>
                            </Link>
                        </Button>
                    )}

                    {canOpenProposalDrawer && translation && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => onOpenProposal(answer)}
                            className="h-8 gap-1 px-2.5 text-xs"
                            data-test={`suggest-answer-edit-trigger-${answer.id}`}
                        >
                            <PenLine className="size-3.5" aria-hidden="true" />
                            <span>
                                {t(
                                    'common:versions.actions.suggestEditOrTranslate',
                                )}
                            </span>
                        </Button>
                    )}

                    {canModerateAnswers && (
                        <Form
                            {...questionsRoutes.destroyAnswerForm(answer.id)}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    variant="ghost"
                                    size="sm"
                                    disabled={processing}
                                    className="h-8 gap-1 px-2 text-xs text-destructive hover:text-destructive"
                                    data-test={`delete-answer-button-${answer.id}`}
                                >
                                    <Trash2
                                        className="size-3.5"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        {t('answers:actions.deleteAnswer')}
                                    </span>
                                </Button>
                            )}
                        </Form>
                    )}
                </div>
            </header>

            <div
                id={panelId}
                role="tabpanel"
                aria-labelledby={
                    activeTier === 'short' ? shortTabId : detailedTabId
                }
                lang={answerLang}
                dir={answerDir}
                className="max-w-prose text-sm leading-relaxed whitespace-pre-line text-foreground sm:text-base"
            >
                {activeTier === 'short'
                    ? translation?.short_answer
                    : translation?.detailed_answer}
            </div>

            {citations.length > 0 && (
                <div
                    className="flex flex-col gap-2 border-t border-border pt-4"
                    data-test={`answer-${answer.id}-citations`}
                >
                    <div className="flex items-center gap-1.5 text-xs font-semibold text-foreground">
                        <BookMarked
                            className="size-3.5 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <span>{t('answers:citationsHeading')}</span>
                    </div>
                    <div className="flex flex-wrap gap-1.5">
                        {citations.map((anchor, index) => (
                            <Badge
                                key={`${anchor}-${index}`}
                                variant="outline"
                                className="text-xs font-normal"
                            >
                                {anchor}
                            </Badge>
                        ))}
                    </div>
                </div>
            )}

            {answer.methodology_steps.length > 0 && (
                <div className="border-t border-border pt-4">
                    <MethodologyStepsTimeline
                        steps={answer.methodology_steps}
                    />
                </div>
            )}
        </article>
    );
}

function DeferredPanelSkeleton({ rows = 3 }: { rows?: number }) {
    return (
        <div
            className="flex flex-col gap-3"
            aria-busy="true"
            data-test="deferred-panel-skeleton"
        >
            {Array.from({ length: rows }, (_, index) => (
                <div key={index} className="flex flex-col gap-2">
                    <Skeleton className="h-4 w-4/5" />
                    <Skeleton className="h-3 w-1/2" />
                </div>
            ))}
        </div>
    );
}

export default function QuestionShowPage({
    question,
    fallbackNotice,
    answers,
    relatedQuestions,
    comments,
    revisionSummary,
}: QuestionShowPageProps) {
    const { auth, locale } = usePage().props;
    const { t, i18n: activeI18n } = useTranslation([
        'questions',
        'answers',
        'comments',
        'common',
    ]);
    const [proposalTarget, setProposalTarget] =
        useState<VersionProposalTarget | null>(null);
    const [proposalDrawerOpen, setProposalDrawerOpen] = useState(false);

    const currentUser = auth.user;
    const currentUserId =
        currentUser?.id !== null && currentUser?.id !== undefined
            ? Number(currentUser.id)
            : null;
    const userPermissions = currentUser?.permissions ?? [];
    const userRoles = currentUser?.roles ?? [];
    const isSuperAdmin = userRoles.includes('super-admin');
    const canProposeEdits =
        currentUser !== null &&
        currentUser.is_active !== false &&
        (isSuperAdmin || userPermissions.includes('versions.propose'));
    const canSubmitTranslations =
        currentUser !== null &&
        currentUser.is_active !== false &&
        (isSuperAdmin || userPermissions.includes('translations.submit'));
    const canOpenProposalDrawer = canProposeEdits || canSubmitTranslations;
    const canModerateAnswers =
        currentUser !== null &&
        currentUser.is_active !== false &&
        (isSuperAdmin || userPermissions.includes('answers.moderate'));
    const fallbackCanDelete =
        currentUser !== null &&
        currentUser.is_active !== false &&
        (isSuperAdmin ||
            userPermissions.includes('questions.moderate') ||
            (currentUserId !== null &&
                question.author?.id === currentUserId &&
                userPermissions.includes('questions.submit') &&
                answers.length === 0));
    const canDeleteQuestion = question.can_delete ?? fallbackCanDelete;

    const activeCode =
        locale?.active.code ?? activeI18n.resolvedLanguage ?? DEFAULT_LOCALE;
    const activeDirection = getLocaleDirection(
        activeCode,
        locale?.active.direction,
    );
    const isRtl = activeDirection === 'rtl';

    const pageTitle = t('questions:page.title');
    const translation = question.translation;
    const questionTitle = translation?.title ?? `#${question.id}`;
    const questionLang = translation?.language?.code ?? activeCode;
    const questionDir = getLocaleDirection(
        questionLang,
        translation?.language?.direction ?? activeDirection,
    );
    const BackIcon = isRtl ? ArrowRight : ArrowLeft;

    const handleOpenQuestionProposal = () => {
        if (!translation) {
            return;
        }

        const baseVersionId =
            revisionSummary?.question_translation?.[translation.id]
                ?.latest_approved_version_id ?? null;

        setProposalTarget({
            kind: 'question_translation',
            parentId: question.id,
            translationId: translation.id,
            baseVersionId,
            currentLanguageCode: questionLang,
            existingLanguageCodes: question.available_languages,
            initialTitle: translation.title,
            initialBody: translation.body,
        });
        setProposalDrawerOpen(true);
    };

    const handleOpenAnswerProposal = (answerItem: PublishedAnswerItem) => {
        const answerTranslation = answerItem.translation;

        if (!answerTranslation) {
            return;
        }

        const answerLangCode = answerTranslation.language?.code ?? activeCode;
        const baseVersionId =
            revisionSummary?.answer_translation?.[answerTranslation.id]
                ?.latest_approved_version_id ?? null;
        const existingAnswerLanguages = revisionSummary
            ?.answer_available_languages?.[answerItem.id] ?? [answerLangCode];

        setProposalTarget({
            kind: 'answer_translation',
            parentId: answerItem.id,
            translationId: answerTranslation.id,
            baseVersionId,
            currentLanguageCode: answerLangCode,
            existingLanguageCodes: existingAnswerLanguages,
            initialShortAnswer: answerTranslation.short_answer,
            initialDetailedAnswer: answerTranslation.detailed_answer,
        });
        setProposalDrawerOpen(true);
    };

    useEffect(() => {
        setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
            breadcrumbs: [
                {
                    title: pageTitle,
                    href: questionsRoutes.index(),
                },
                {
                    title: questionTitle,
                    href: questionsRoutes.show(question.id),
                },
            ],
        });
    }, [pageTitle, question.id, questionTitle]);

    return (
        <>
            <Head title={questionTitle} />

            <div className="mx-auto flex w-full max-w-6xl flex-col gap-8 px-4 py-8 sm:px-6 lg:px-8">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Button variant="ghost" size="sm" className="-ms-2" asChild>
                        <Link
                            href={questionsRoutes.browseUrl({
                                lang: activeCode,
                            })}
                        >
                            <BackIcon className="size-4" aria-hidden="true" />
                            <span>
                                {t('questions:navigation.backToQuestions')}
                            </span>
                        </Link>
                    </Button>

                    <div className="flex flex-wrap items-center gap-2">
                        {translation && (
                            <Button
                                variant="ghost"
                                size="sm"
                                asChild
                                className="gap-1.5 text-xs text-muted-foreground hover:text-foreground"
                                data-test="question-revision-history-link"
                            >
                                <Link
                                    href={versionsRoutes.historyUrl(
                                        'question_translation',
                                        translation.id,
                                        activeCode,
                                    )}
                                >
                                    <History
                                        className="size-3.5"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        {t(
                                            'common:versions.actions.viewHistory',
                                        )}
                                    </span>
                                </Link>
                            </Button>
                        )}

                        {canOpenProposalDrawer && translation && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={handleOpenQuestionProposal}
                                className="gap-1.5 text-xs"
                                data-test="suggest-question-edit-trigger"
                            >
                                <PenLine
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                                <span>
                                    {t(
                                        'common:versions.actions.suggestEditOrTranslate',
                                    )}
                                </span>
                            </Button>
                        )}

                        {canDeleteQuestion && (
                            <Dialog>
                                <DialogTrigger asChild>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="gap-1.5 text-destructive hover:text-destructive"
                                        data-test="delete-question-trigger"
                                    >
                                        <Trash2
                                            className="size-3.5"
                                            aria-hidden="true"
                                        />
                                        <span>
                                            {t(
                                                'questions:actions.deleteQuestion',
                                            )}
                                        </span>
                                    </Button>
                                </DialogTrigger>
                                <DialogContent>
                                    <DialogTitle>
                                        {t(
                                            'questions:actions.confirmDeleteTitle',
                                        )}
                                    </DialogTitle>
                                    <DialogDescription>
                                        {t(
                                            'questions:actions.confirmDeleteDescription',
                                        )}
                                    </DialogDescription>

                                    <Form
                                        {...questionsRoutes.destroyForm(
                                            question.id,
                                        )}
                                    >
                                        {({ processing }) => (
                                            <DialogFooter className="gap-2">
                                                <DialogClose asChild>
                                                    <Button variant="secondary">
                                                        {t(
                                                            'questions:actions.cancel',
                                                        )}
                                                    </Button>
                                                </DialogClose>
                                                <Button
                                                    type="submit"
                                                    variant="destructive"
                                                    disabled={processing}
                                                    data-test="confirm-delete-question-button"
                                                >
                                                    {t(
                                                        'questions:actions.confirmDeleteButton',
                                                    )}
                                                </Button>
                                            </DialogFooter>
                                        )}
                                    </Form>
                                </DialogContent>
                            </Dialog>
                        )}
                    </div>
                </div>

                {/* Clarification Q3 Missing-Translation Fallback Notice */}
                <FallbackTranslationBanner
                    fallbackNotice={fallbackNotice}
                    availableLanguages={question.available_languages}
                />

                <div className="grid grid-cols-1 gap-8 lg:grid-cols-12">
                    {/* Primary Question & Dual-Tier Answers Column */}
                    <div className="flex flex-col gap-8 lg:col-span-8">
                        <section
                            className="flex flex-col gap-5 rounded-xl border border-border bg-card p-6"
                            data-test="question-detail-section"
                        >
                            <div
                                className="flex flex-col gap-4"
                                lang={questionLang}
                                dir={questionDir}
                            >
                                <h1 className="text-2xl leading-snug font-semibold tracking-tight text-foreground sm:text-3xl">
                                    {questionTitle}
                                </h1>

                                {translation?.body && (
                                    <p className="max-w-prose text-sm leading-relaxed whitespace-pre-line text-foreground/90 sm:text-base">
                                        {translation.body}
                                    </p>
                                )}
                            </div>

                            <footer className="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4 text-xs text-muted-foreground">
                                <div className="flex flex-wrap items-center gap-2">
                                    {question.author && (
                                        <span className="font-medium text-foreground">
                                            {t('common:attribution.byAuthor', {
                                                name: question.author.name,
                                            })}
                                        </span>
                                    )}
                                    {question.available_languages.map(
                                        (langCode) => (
                                            <Badge
                                                key={langCode}
                                                variant="secondary"
                                                className="text-[11px] font-medium"
                                                lang={langCode}
                                                dir={getLocaleDirection(
                                                    langCode,
                                                )}
                                            >
                                                {resolveLocaleDisplayName(
                                                    langCode,
                                                    locale?.available,
                                                )}
                                            </Badge>
                                        ),
                                    )}
                                </div>

                                <div className="flex flex-wrap items-center gap-1.5">
                                    {question.categories.map((category) => (
                                        <Badge
                                            key={`cat-${category.id}`}
                                            variant="outline"
                                            asChild
                                        >
                                            <Link
                                                href={questionsRoutes.browseUrl(
                                                    {
                                                        category_slug:
                                                            category.slug,
                                                        lang: activeCode,
                                                    },
                                                )}
                                            >
                                                {category.name ?? category.slug}
                                            </Link>
                                        </Badge>
                                    ))}
                                    {question.tags.map((tag) => (
                                        <Badge
                                            key={`tag-${tag.id}`}
                                            variant="outline"
                                            asChild
                                        >
                                            <Link
                                                href={questionsRoutes.browseUrl(
                                                    {
                                                        tag_slug: tag.slug,
                                                        lang: activeCode,
                                                    },
                                                )}
                                            >
                                                #{tag.name ?? tag.slug}
                                            </Link>
                                        </Badge>
                                    ))}
                                </div>
                            </footer>
                        </section>

                        {/* Approved Answers + Ordered Methodology Steps */}
                        <section
                            className="flex flex-col gap-4"
                            aria-labelledby="published-answers-heading"
                        >
                            <h2
                                id="published-answers-heading"
                                className="text-lg font-semibold text-foreground"
                            >
                                {t('answers:heading', {
                                    count: answers.length,
                                })}
                            </h2>

                            {answers.length === 0 ? (
                                <p className="rounded-xl border border-dashed border-border bg-card/50 p-6 text-sm text-muted-foreground">
                                    {t('answers:empty')}
                                </p>
                            ) : (
                                answers.map((answer) => (
                                    <AnswerTierArticle
                                        key={answer.id}
                                        answer={answer}
                                        localeCode={activeCode}
                                        defaultDirection={activeDirection}
                                        availableLanguages={locale?.available}
                                        canModerateAnswers={canModerateAnswers}
                                        canOpenProposalDrawer={
                                            canOpenProposalDrawer
                                        }
                                        onOpenProposal={
                                            handleOpenAnswerProposal
                                        }
                                    />
                                ))
                            )}
                        </section>

                        {/* Dual-Tier Answer & 7-Methodology Step Composer */}
                        <AnswerComposer questionId={question.id} />

                        {/* Deferred Reader Comments, Inline Composer & Owner Controls */}
                        <QuestionCommentsSection
                            questionId={question.id}
                            comments={comments}
                        />
                    </div>

                    {/* Secondary Deferred Related Questions Rail */}
                    <aside className="flex flex-col gap-6 lg:col-span-4">
                        <section
                            className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5"
                            aria-labelledby="related-questions-heading"
                            data-test="deferred-related-questions-section"
                        >
                            <div className="flex items-center gap-2">
                                <Link2
                                    className="size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <h2
                                    id="related-questions-heading"
                                    className="text-sm font-semibold text-foreground"
                                >
                                    {t('questions:related.heading')}
                                </h2>
                            </div>

                            {relatedQuestions === undefined ? (
                                <DeferredPanelSkeleton rows={3} />
                            ) : relatedQuestions.length === 0 ? (
                                <p className="text-xs leading-relaxed text-muted-foreground">
                                    {t('questions:related.empty')}
                                </p>
                            ) : (
                                <ul className="flex flex-col gap-2.5">
                                    {relatedQuestions.map((related) => (
                                        <li key={related.id}>
                                            <Link
                                                href={questionsRoutes.detailUrl(
                                                    related.id,
                                                    activeCode,
                                                )}
                                                className="block rounded-md px-2.5 py-2 text-sm font-medium text-foreground/90 transition-colors hover:bg-accent hover:text-accent-foreground"
                                            >
                                                {related.title ??
                                                    `#${related.id}`}
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    </aside>
                </div>
            </div>

            <SuggestVersionProposalDrawer
                target={proposalTarget}
                open={proposalDrawerOpen}
                onOpenChange={setProposalDrawerOpen}
                canProposeEdits={canProposeEdits}
                canSubmitTranslations={canSubmitTranslations}
            />
        </>
    );
}

QuestionShowPage.layout = {
    breadcrumbs: [
        {
            title: 'Questions',
            href: questionsRoutes.index(),
        },
    ],
};
