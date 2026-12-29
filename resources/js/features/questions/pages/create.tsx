import { Form, Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, ShieldAlert } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/shared/components/feedback/input-error';
import { Button } from '@/shared/components/ui/button/button';
import { Input } from '@/shared/components/ui/input/input';
import { Label } from '@/shared/components/ui/label/label';
import {
    DEFAULT_LOCALE,
    getLocaleDirection,
    resolveLocaleDisplayName,
} from '@/shared/lib/localization';
import type { BreadcrumbItem } from '@/shared/types';
import { questionsRoutes } from '../api/questions-api';
import type {
    QuestionCreatePageProps,
    QuestionLanguageOption,
} from '../types/question.types';
import { detectQuestionLanguage } from '../utils/detect-question-language';

function resolveFirstFieldError(
    errors: Record<string, string | undefined>,
    prefix: string,
): string | undefined {
    if (errors[prefix]) {
        return errors[prefix];
    }

    const matchingKey = Object.keys(errors).find((key) =>
        key.startsWith(`${prefix}.`),
    );

    return matchingKey ? errors[matchingKey] : undefined;
}

export default function QuestionCreatePage({
    canAssignEditorialMetadata,
    languages = [],
    questionCategories = [],
    tags = [],
}: QuestionCreatePageProps) {
    const { auth, locale } = usePage().props;
    const { t, i18n: activeI18n } = useTranslation(['questions', 'common']);

    const activeCode =
        locale?.active.code ?? activeI18n.resolvedLanguage ?? DEFAULT_LOCALE;
    const activeDirection = getLocaleDirection(
        activeCode,
        locale?.active.direction,
    );
    const isRtl = activeDirection === 'rtl';

    const userPermissions = auth.user?.permissions ?? [];
    const userRoles = auth.user?.roles ?? [];
    const isSuperAdmin = userRoles.includes('super-admin');
    const isAdmin = userRoles.includes('admin') || isSuperAdmin;
    const canPublishDirectly =
        userPermissions.includes('questions.publish') || isSuperAdmin;
    const hasEditorialMetadataAccess =
        canAssignEditorialMetadata ??
        (isAdmin ||
            canPublishDirectly ||
            userPermissions.includes('questions.moderate'));

    const [selectedLanguageId, setSelectedLanguageId] = useState<string>('');
    const [titleValue, setTitleValue] = useState<string>('');
    const [bodyValue, setBodyValue] = useState<string>('');

    const availableLanguageOptions = useMemo<QuestionLanguageOption[]>(() => {
        if (languages.length > 0) {
            return languages;
        }

        return (locale?.available ?? []).filter(
            (language): language is QuestionLanguageOption =>
                typeof language.id === 'number',
        );
    }, [languages, locale?.available]);

    const activeSelectedLanguage =
        selectedLanguageId !== ''
            ? availableLanguageOptions.find(
                  (language) => String(language.id) === selectedLanguageId,
              )
            : undefined;

    const detectedLanguage = useMemo(
        () =>
            detectQuestionLanguage(
                titleValue,
                bodyValue,
                locale?.available,
                activeCode,
            ),
        [activeCode, bodyValue, locale?.available, titleValue],
    );

    const contentLang = activeSelectedLanguage
        ? activeSelectedLanguage.code
        : detectedLanguage.code;
    const contentDir = activeSelectedLanguage
        ? getLocaleDirection(
              activeSelectedLanguage.code,
              activeSelectedLanguage.direction,
          )
        : detectedLanguage.direction;

    const questionsIndexTitle = t('questions:page.title');
    const createPageTitle = t('questions:create.pageTitle');
    const BackIcon = isRtl ? ArrowRight : ArrowLeft;

    useEffect(() => {
        setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
            breadcrumbs: [
                {
                    title: questionsIndexTitle,
                    href: questionsRoutes.index(),
                },
                {
                    title: createPageTitle,
                    href: questionsRoutes.create(),
                },
            ],
        });
    }, [createPageTitle, questionsIndexTitle]);

    return (
        <>
            <Head title={createPageTitle} />

            <div className="mx-auto flex w-full max-w-4xl flex-col gap-6 px-4 py-8 sm:px-6 lg:px-8">
                <div>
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
                </div>

                <header className="flex flex-col gap-2">
                    <h1 className="text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
                        {createPageTitle}
                    </h1>
                    <p className="max-w-prose text-sm leading-relaxed text-muted-foreground sm:text-base">
                        {t('questions:create.subtitle')}
                    </p>
                </header>

                {/* Clarification Q1 Pending-Approval & Reviewer Taxonomy Notice */}
                <aside
                    role="status"
                    className="flex items-start gap-3 rounded-xl border border-amber-500/35 bg-amber-500/10 p-4 text-sm text-foreground"
                    data-test="pending-approval-notice"
                >
                    <ShieldAlert
                        className="mt-0.5 size-5 shrink-0 text-amber-600 dark:text-amber-400"
                        aria-hidden="true"
                    />
                    <div className="flex flex-col gap-1">
                        <p className="font-semibold">
                            {t('questions:create.pendingNoticeTitle')}
                        </p>
                        <p className="leading-relaxed text-muted-foreground">
                            {t('questions:create.pendingNoticeBody')}
                        </p>
                    </div>
                </aside>

                <Form
                    {...questionsRoutes.storeForm()}
                    className="flex flex-col gap-6 rounded-xl border border-border bg-card p-6"
                    data-test="create-question-form"
                >
                    {({ errors, processing }) => {
                        const categoryError = resolveFirstFieldError(
                            errors,
                            'category_ids',
                        );
                        const tagError = resolveFirstFieldError(
                            errors,
                            'tag_ids',
                        );

                        return (
                            <>
                                {/* Title */}
                                <div className="grid gap-2">
                                    <Label htmlFor="question-title">
                                        {t(
                                            'questions:create.fields.titleLabel',
                                        )}
                                    </Label>
                                    <Input
                                        id="question-title"
                                        name="title"
                                        type="text"
                                        required
                                        maxLength={255}
                                        value={titleValue}
                                        onChange={(event) =>
                                            setTitleValue(event.target.value)
                                        }
                                        lang={contentLang}
                                        dir={contentDir}
                                        placeholder={t(
                                            'questions:create.fields.titlePlaceholder',
                                        )}
                                        data-test="question-title-input"
                                    />
                                    <InputError message={errors.title} />
                                </div>

                                {/* Body */}
                                <div className="grid gap-2">
                                    <Label htmlFor="question-body">
                                        {t('questions:create.fields.bodyLabel')}
                                    </Label>
                                    <textarea
                                        id="question-body"
                                        name="body"
                                        required
                                        minLength={20}
                                        rows={6}
                                        value={bodyValue}
                                        onChange={(event) =>
                                            setBodyValue(event.target.value)
                                        }
                                        lang={contentLang}
                                        dir={contentDir}
                                        placeholder={t(
                                            'questions:create.fields.bodyPlaceholder',
                                        )}
                                        className="flex min-h-36 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm leading-relaxed text-foreground shadow-xs transition-colors placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:opacity-50"
                                        data-test="question-body-input"
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        {t('questions:create.fields.bodyHint')}
                                    </p>
                                    <InputError message={errors.body} />
                                </div>

                                {/* Editorial Metadata Controls (Admin & questions.moderate reviewers only) */}
                                {hasEditorialMetadataAccess && (
                                    <>
                                        {/* Optional Editorial Language Override */}
                                        <div className="grid gap-2">
                                            <Label htmlFor="question-language-id">
                                                {t(
                                                    'questions:create.fields.languageLabel',
                                                )}
                                            </Label>
                                            <select
                                                id="question-language-id"
                                                name="language_id"
                                                value={selectedLanguageId}
                                                onChange={(event) =>
                                                    setSelectedLanguageId(
                                                        event.target.value,
                                                    )
                                                }
                                                className="flex h-10 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm text-foreground shadow-xs transition-colors focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:opacity-50"
                                                data-test="question-language-select"
                                            >
                                                <option value="">
                                                    {t(
                                                        'questions:create.fields.languageAutoDetect',
                                                    )}
                                                </option>
                                                {availableLanguageOptions.map(
                                                    (language) => (
                                                        <option
                                                            key={language.id}
                                                            value={language.id}
                                                        >
                                                            {resolveLocaleDisplayName(
                                                                language.code,
                                                                locale?.available,
                                                            ) || language.name}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                            <InputError
                                                message={errors.language_id}
                                            />
                                        </div>

                                        {/* Editorial Question Categories */}
                                        <fieldset className="grid gap-3">
                                            <legend className="text-sm font-medium text-foreground">
                                                {t(
                                                    'questions:create.fields.categoriesLabel',
                                                )}
                                            </legend>

                                            {questionCategories.length === 0 ? (
                                                <p className="text-xs text-muted-foreground">
                                                    {t(
                                                        'questions:create.fields.categoriesEmpty',
                                                    )}
                                                </p>
                                            ) : (
                                                <div className="grid grid-cols-1 gap-3 rounded-lg border border-border bg-muted/20 p-4 sm:grid-cols-2">
                                                    {questionCategories.map(
                                                        (category) => (
                                                            <div
                                                                key={
                                                                    category.id
                                                                }
                                                                className="flex flex-col gap-2"
                                                            >
                                                                <label className="inline-flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
                                                                    <input
                                                                        type="checkbox"
                                                                        name="category_ids[]"
                                                                        value={
                                                                            category.id
                                                                        }
                                                                        className="size-4 rounded border-input accent-primary"
                                                                        data-test={`question-category-checkbox-${category.id}`}
                                                                    />
                                                                    <span>
                                                                        {category.name ??
                                                                            category.slug}
                                                                    </span>
                                                                </label>

                                                                {category
                                                                    .children
                                                                    .length >
                                                                    0 && (
                                                                    <div className="ms-5 flex flex-col gap-1.5 border-s border-border ps-3">
                                                                        {category.children.map(
                                                                            (
                                                                                child,
                                                                            ) => (
                                                                                <label
                                                                                    key={
                                                                                        child.id
                                                                                    }
                                                                                    className="inline-flex cursor-pointer items-center gap-2 text-xs text-muted-foreground hover:text-foreground"
                                                                                >
                                                                                    <input
                                                                                        type="checkbox"
                                                                                        name="category_ids[]"
                                                                                        value={
                                                                                            child.id
                                                                                        }
                                                                                        className="size-3.5 rounded border-input accent-primary"
                                                                                        data-test={`question-category-checkbox-${child.id}`}
                                                                                    />
                                                                                    <span>
                                                                                        {child.name ??
                                                                                            child.slug}
                                                                                    </span>
                                                                                </label>
                                                                            ),
                                                                        )}
                                                                    </div>
                                                                )}
                                                            </div>
                                                        ),
                                                    )}
                                                </div>
                                            )}

                                            <InputError
                                                message={categoryError}
                                            />
                                        </fieldset>

                                        {/* Editorial Thematic Tags */}
                                        <fieldset className="grid gap-3">
                                            <legend className="text-sm font-medium text-foreground">
                                                {t(
                                                    'questions:create.fields.tagsLabel',
                                                )}
                                            </legend>

                                            {tags.length === 0 ? (
                                                <p className="text-xs text-muted-foreground">
                                                    {t(
                                                        'questions:create.fields.tagsEmpty',
                                                    )}
                                                </p>
                                            ) : (
                                                <div className="flex flex-wrap gap-2">
                                                    {tags.map((tag) => (
                                                        <label
                                                            key={tag.id}
                                                            className="inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-border bg-background px-3 py-1.5 text-xs font-medium text-foreground transition-colors hover:bg-accent"
                                                        >
                                                            <input
                                                                type="checkbox"
                                                                name="tag_ids[]"
                                                                value={tag.id}
                                                                className="size-3.5 rounded border-input accent-primary"
                                                                data-test={`question-tag-checkbox-${tag.id}`}
                                                            />
                                                            <span>
                                                                #
                                                                {tag.name ??
                                                                    tag.slug}
                                                            </span>
                                                        </label>
                                                    ))}
                                                </div>
                                            )}

                                            <InputError message={tagError} />
                                        </fieldset>
                                    </>
                                )}

                                {/* Direct Publish Option (questions.publish actors only) */}
                                {canPublishDirectly && (
                                    <div className="rounded-lg border border-border bg-muted/30 p-3.5">
                                        <label className="inline-flex cursor-pointer items-center gap-2.5 text-sm font-medium text-foreground">
                                            <input
                                                type="checkbox"
                                                name="publish_immediately"
                                                value="1"
                                                className="size-4 rounded border-input accent-primary"
                                                data-test="publish-immediately-checkbox"
                                            />
                                            <span>
                                                {t(
                                                    'questions:create.fields.publishImmediatelyLabel',
                                                )}
                                            </span>
                                        </label>
                                        <InputError
                                            message={errors.publish_immediately}
                                        />
                                    </div>
                                )}

                                <div className="flex flex-wrap items-center justify-end gap-3 border-t border-border pt-4">
                                    <Button variant="outline" asChild>
                                        <Link
                                            href={questionsRoutes.browseUrl({
                                                lang: activeCode,
                                            })}
                                        >
                                            {t('questions:actions.cancel')}
                                        </Link>
                                    </Button>

                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        data-test="submit-question-button"
                                    >
                                        {processing
                                            ? t(
                                                  'questions:create.submittingButton',
                                              )
                                            : t(
                                                  'questions:create.submitButton',
                                              )}
                                    </Button>
                                </div>
                            </>
                        );
                    }}
                </Form>
            </div>
        </>
    );
}

QuestionCreatePage.layout = {
    breadcrumbs: [
        {
            title: 'Questions',
            href: questionsRoutes.index(),
        },
        {
            title: 'Submit Question',
            href: questionsRoutes.create(),
        },
    ],
};
