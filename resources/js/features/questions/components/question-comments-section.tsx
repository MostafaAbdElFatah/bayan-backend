import { Form, Link, usePage } from '@inertiajs/react';
import { MessageSquare, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/shared/components/feedback/input-error';
import { Badge } from '@/shared/components/ui/badge/badge';
import { Button } from '@/shared/components/ui/button/button';
import { Label } from '@/shared/components/ui/label/label';
import { Skeleton } from '@/shared/components/ui/skeleton/skeleton';
import {
    getLocaleDirection,
    resolveLocaleDisplayName,
} from '@/shared/lib/localization';
import { questionsRoutes } from '../api/questions-api';
import type { QuestionCommentItem } from '../types/question.types';

function CommentsSkeleton({ rows = 3 }: { rows?: number }) {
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

export function QuestionCommentsSection({
    questionId,
    activeCode,
    comments,
}: {
    questionId: number;
    activeCode: string;
    comments?: QuestionCommentItem[];
}) {
    const { auth, locale } = usePage().props;
    const { t } = useTranslation(['comments', 'common']);

    const availableLanguages = locale?.available ?? [];
    const defaultCommentLanguage =
        availableLanguages.find((language) => language.code === activeCode)
            ?.code ??
        availableLanguages[0]?.code ??
        activeCode;

    const [composerLanguageCode, setComposerLanguageCode] = useState<string>(
        defaultCommentLanguage,
    );
    const [editingCommentId, setEditingCommentId] = useState<number | null>(
        null,
    );

    const currentUser = auth.user;
    const currentUserId =
        currentUser?.id !== null && currentUser?.id !== undefined
            ? Number(currentUser.id)
            : null;
    const permissions = currentUser?.permissions ?? [];
    const roles = currentUser?.roles ?? [];
    const isSuperAdmin = roles.includes('super-admin');
    const canCreateComment =
        currentUser !== null &&
        currentUser.is_active !== false &&
        (isSuperAdmin || permissions.includes('comments.create'));
    const canModerateComments =
        currentUser !== null &&
        currentUser.is_active !== false &&
        (isSuperAdmin || permissions.includes('comments.moderate'));

    const canManageComment = (comment: QuestionCommentItem): boolean => {
        if (currentUser === null || currentUser.is_active === false) {
            return false;
        }

        if (canModerateComments) {
            return true;
        }

        return (
            canCreateComment &&
            currentUserId !== null &&
            comment.author?.id === currentUserId
        );
    };

    return (
        <section
            className="flex flex-col gap-5 rounded-xl border border-border bg-card p-6"
            aria-labelledby="question-comments-heading"
            data-test="deferred-comments-section"
        >
            <div className="flex items-center gap-2">
                <MessageSquare
                    className="size-4 text-muted-foreground"
                    aria-hidden="true"
                />
                <h2
                    id="question-comments-heading"
                    className="text-base font-semibold text-foreground"
                >
                    {t('comments:heading')}
                </h2>
            </div>

            {comments === undefined ? (
                <CommentsSkeleton rows={3} />
            ) : comments.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('comments:empty')}
                </p>
            ) : (
                <ul className="flex flex-col divide-y divide-border">
                    {comments.map((comment) => {
                        const isEditing = editingCommentId === comment.id;
                        const canManage = canManageComment(comment);
                        const commentDir = getLocaleDirection(
                            comment.language_code,
                        );

                        return (
                            <li
                                key={comment.id}
                                className="flex flex-col gap-2.5 py-3.5 first:pt-0 last:pb-0"
                                data-test={`question-comment-${comment.id}`}
                            >
                                {isEditing ? (
                                    <Form
                                        {...questionsRoutes.updateCommentForm(
                                            comment.id,
                                        )}
                                        options={{ preserveScroll: true }}
                                        onSuccess={() =>
                                            setEditingCommentId(null)
                                        }
                                        className="flex flex-col gap-3 rounded-lg border border-border bg-muted/20 p-3.5"
                                        data-test={`edit-comment-form-${comment.id}`}
                                    >
                                        {({ errors, processing }) => (
                                            <>
                                                {availableLanguages.length >
                                                0 ? (
                                                    <div className="grid gap-1.5 sm:max-w-xs">
                                                        <Label
                                                            htmlFor={`edit-comment-lang-${comment.id}`}
                                                            className="text-xs"
                                                        >
                                                            {t(
                                                                'comments:composer.languageLabel',
                                                            )}
                                                        </Label>
                                                        <select
                                                            id={`edit-comment-lang-${comment.id}`}
                                                            name="language_code"
                                                            defaultValue={
                                                                comment.language_code
                                                            }
                                                            className="flex h-9 w-full rounded-md border border-input bg-background px-2.5 py-1 text-xs text-foreground shadow-xs focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                                                        >
                                                            {availableLanguages.map(
                                                                (language) => (
                                                                    <option
                                                                        key={
                                                                            language.code
                                                                        }
                                                                        value={
                                                                            language.code
                                                                        }
                                                                    >
                                                                        {resolveLocaleDisplayName(
                                                                            language.code,
                                                                            availableLanguages,
                                                                        ) ||
                                                                            language.name}
                                                                    </option>
                                                                ),
                                                            )}
                                                        </select>
                                                        <InputError
                                                            message={
                                                                errors.language_code
                                                            }
                                                        />
                                                    </div>
                                                ) : (
                                                    <input
                                                        type="hidden"
                                                        name="language_code"
                                                        value={
                                                            comment.language_code
                                                        }
                                                    />
                                                )}

                                                <div className="grid gap-1.5">
                                                    <textarea
                                                        name="body"
                                                        required
                                                        maxLength={5000}
                                                        rows={3}
                                                        defaultValue={
                                                            comment.body
                                                        }
                                                        lang={
                                                            comment.language_code
                                                        }
                                                        dir={commentDir}
                                                        className="flex min-h-20 w-full rounded-md border border-input bg-background px-3 py-2 text-sm leading-relaxed text-foreground shadow-xs focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                                                        data-test={`edit-comment-body-${comment.id}`}
                                                    />
                                                    <InputError
                                                        message={errors.body}
                                                    />
                                                </div>

                                                <div className="flex items-center justify-end gap-2">
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() =>
                                                            setEditingCommentId(
                                                                null,
                                                            )
                                                        }
                                                    >
                                                        {t(
                                                            'comments:actions.cancel',
                                                        )}
                                                    </Button>
                                                    <Button
                                                        type="submit"
                                                        size="sm"
                                                        disabled={processing}
                                                        data-test={`save-comment-button-${comment.id}`}
                                                    >
                                                        {processing
                                                            ? t(
                                                                  'comments:actions.saving',
                                                              )
                                                            : t(
                                                                  'comments:actions.save',
                                                              )}
                                                    </Button>
                                                </div>
                                            </>
                                        )}
                                    </Form>
                                ) : (
                                    <>
                                        <p
                                            lang={comment.language_code}
                                            dir={commentDir}
                                            className="text-sm leading-relaxed whitespace-pre-line text-foreground"
                                        >
                                            {comment.body}
                                        </p>

                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                                {comment.author && (
                                                    <span>
                                                        {t(
                                                            'common:attribution.byAuthor',
                                                            {
                                                                name: comment
                                                                    .author
                                                                    .name,
                                                            },
                                                        )}
                                                    </span>
                                                )}
                                                <Badge
                                                    variant="secondary"
                                                    className="text-[10px] font-medium"
                                                    lang={comment.language_code}
                                                    dir={commentDir}
                                                >
                                                    {resolveLocaleDisplayName(
                                                        comment.language_code,
                                                        availableLanguages,
                                                    )}
                                                </Badge>
                                            </div>

                                            {canManage && (
                                                <div
                                                    className="flex items-center gap-1"
                                                    data-test={`comment-owner-controls-${comment.id}`}
                                                >
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        className="h-7 gap-1 px-2 text-xs"
                                                        onClick={() =>
                                                            setEditingCommentId(
                                                                comment.id,
                                                            )
                                                        }
                                                        data-test={`edit-comment-button-${comment.id}`}
                                                    >
                                                        <Pencil
                                                            className="size-3"
                                                            aria-hidden="true"
                                                        />
                                                        <span>
                                                            {t(
                                                                'comments:actions.edit',
                                                            )}
                                                        </span>
                                                    </Button>

                                                    <Form
                                                        {...questionsRoutes.destroyCommentForm(
                                                            comment.id,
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
                                                                disabled={
                                                                    processing
                                                                }
                                                                className="h-7 gap-1 px-2 text-xs text-destructive hover:text-destructive"
                                                                data-test={`delete-comment-button-${comment.id}`}
                                                            >
                                                                <Trash2
                                                                    className="size-3"
                                                                    aria-hidden="true"
                                                                />
                                                                <span>
                                                                    {t(
                                                                        'comments:actions.delete',
                                                                    )}
                                                                </span>
                                                            </Button>
                                                        )}
                                                    </Form>
                                                </div>
                                            )}
                                        </div>
                                    </>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}

            {/* Inline Comment Composer or Guest Sign-In Prompt */}
            {canCreateComment ? (
                <Form
                    {...questionsRoutes.storeCommentForm(questionId)}
                    resetOnSuccess
                    options={{ preserveScroll: true }}
                    className="flex flex-col gap-3 border-t border-border pt-4"
                    data-test="comment-composer-form"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <Label
                                    htmlFor="new-comment-body"
                                    className="text-sm font-medium"
                                >
                                    {t('comments:composer.bodyLabel')}
                                </Label>

                                {availableLanguages.length > 0 ? (
                                    <div className="flex items-center gap-2">
                                        <Label
                                            htmlFor="new-comment-language"
                                            className="text-xs text-muted-foreground"
                                        >
                                            {t(
                                                'comments:composer.languageLabel',
                                            )}
                                        </Label>
                                        <select
                                            id="new-comment-language"
                                            name="language_code"
                                            value={composerLanguageCode}
                                            onChange={(event) =>
                                                setComposerLanguageCode(
                                                    event.target.value,
                                                )
                                            }
                                            className="flex h-8 rounded-md border border-input bg-transparent px-2.5 py-1 text-xs text-foreground shadow-xs focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                                            data-test="comment-language-select"
                                        >
                                            {availableLanguages.map(
                                                (language) => (
                                                    <option
                                                        key={language.code}
                                                        value={language.code}
                                                    >
                                                        {resolveLocaleDisplayName(
                                                            language.code,
                                                            availableLanguages,
                                                        ) || language.name}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                    </div>
                                ) : (
                                    <input
                                        type="hidden"
                                        name="language_code"
                                        value={composerLanguageCode}
                                    />
                                )}
                            </div>

                            <InputError message={errors.language_code} />

                            <textarea
                                id="new-comment-body"
                                name="body"
                                required
                                maxLength={5000}
                                rows={3}
                                lang={composerLanguageCode}
                                dir={getLocaleDirection(composerLanguageCode)}
                                placeholder={t(
                                    'comments:composer.bodyPlaceholder',
                                )}
                                className="flex min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm leading-relaxed text-foreground shadow-xs transition-colors placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:opacity-50"
                                data-test="comment-body-input"
                            />
                            <InputError message={errors.body} />

                            <div className="flex justify-end">
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={processing}
                                    data-test="submit-comment-button"
                                >
                                    {processing
                                        ? t(
                                              'comments:composer.submittingButton',
                                          )
                                        : t('comments:composer.submitButton')}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            ) : currentUser === null ? (
                <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4 text-xs text-muted-foreground">
                    <span>{t('comments:signInPrompt')}</span>
                    <Button variant="outline" size="sm" asChild>
                        <Link href={questionsRoutes.login()}>
                            {t('common:auth.logIn')}
                        </Link>
                    </Button>
                </div>
            ) : null}
        </section>
    );
}
