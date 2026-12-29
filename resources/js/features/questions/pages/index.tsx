import { Form, Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import {
    ArrowUpDown,
    BookOpenText,
    ChevronLeft,
    ChevronRight,
    FolderTree,
    Plus,
    Search,
    Tag as TagIcon,
    X,
} from 'lucide-react';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { Badge } from '@/shared/components/ui/badge/badge';
import { Button } from '@/shared/components/ui/button/button';
import { Input } from '@/shared/components/ui/input/input';
import {
    DEFAULT_LOCALE,
    getLocaleDirection,
    resolveLocaleDisplayName,
} from '@/shared/lib/localization';
import { cn } from '@/shared/lib/utils';
import type { BreadcrumbItem } from '@/shared/types';
import { questionsRoutes } from '../api/questions-api';
import type {
    QuestionSortOrder,
    QuestionsIndexPageProps,
    SearchVectorKey,
} from '../types/question.types';
import { formatExcerpt } from '../utils/format-excerpt';

const VECTOR_TRANSLATION_KEYS: Readonly<
    Record<
        SearchVectorKey,
        | 'search.vectors.question'
        | 'search.vectors.answer'
        | 'search.vectors.tag'
        | 'search.vectors.category'
    >
> = {
    question: 'search.vectors.question',
    answer: 'search.vectors.answer',
    tag: 'search.vectors.tag',
    category: 'search.vectors.category',
};

export default function QuestionsIndexPage({
    questions,
    categories,
    tags,
    filters,
}: QuestionsIndexPageProps) {
    const { auth, locale } = usePage().props;
    const { t, i18n: activeI18n } = useTranslation([
        'questions',
        'categories',
        'common',
    ]);

    const userPermissions = auth.user?.permissions ?? [];
    const userRoles = auth.user?.roles ?? [];
    const canAskQuestion =
        auth.user !== null &&
        auth.user.is_active !== false &&
        (userRoles.includes('super-admin') ||
            userPermissions.includes('questions.submit') ||
            userPermissions.includes('questions.publish'));

    const activeCode =
        locale?.active.code ?? activeI18n.resolvedLanguage ?? DEFAULT_LOCALE;
    const activeDirection = getLocaleDirection(
        activeCode,
        locale?.active.direction,
    );
    const isRtl = activeDirection === 'rtl';

    const pageTitle = t('questions:page.title');
    const pageSubtitle = t('questions:page.subtitle');
    const searchPlaceholder = t('questions:search.placeholder');

    const activeCategorySlug =
        filters.category_slug ?? filters.category ?? null;
    const activeTagSlug = filters.tag_slug ?? filters.tag ?? null;
    const activeSort: QuestionSortOrder =
        filters.sort === 'oldest' ? 'oldest' : 'latest';
    const hasActiveFilters = Boolean(
        filters.q ||
        activeCategorySlug ||
        activeTagSlug ||
        activeSort !== 'latest',
    );

    useEffect(() => {
        setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
            breadcrumbs: [
                {
                    title: pageTitle,
                    href: questionsRoutes.index(),
                },
            ],
        });
    }, [pageTitle]);

    const buildFilterHref = (overrides: {
        q?: string | null;
        category_slug?: string | null;
        tag_slug?: string | null;
        sort?: QuestionSortOrder | null;
        page?: number | null;
    }): string =>
        questionsRoutes.browseUrl({
            q: overrides.q !== undefined ? overrides.q : filters.q,
            category_slug:
                overrides.category_slug !== undefined
                    ? overrides.category_slug
                    : activeCategorySlug,
            tag_slug:
                overrides.tag_slug !== undefined
                    ? overrides.tag_slug
                    : activeTagSlug,
            sort: overrides.sort !== undefined ? overrides.sort : activeSort,
            page: overrides.page ?? null,
            lang: activeCode,
        });

    const currentPage = questions.meta.current_page;
    const lastPage = questions.meta.last_page ?? 1;
    const PrevIcon = isRtl ? ChevronRight : ChevronLeft;
    const NextIcon = isRtl ? ChevronLeft : ChevronRight;

    return (
        <>
            <Head title={pageTitle} />

            <div className="mx-auto flex w-full max-w-6xl flex-col gap-8 px-4 py-8 sm:px-6 lg:px-8">
                {/* Page Header & 4-Vector Search Bar */}
                <header className="flex flex-col gap-5 border-b border-border pb-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="flex flex-col gap-2">
                            <h1 className="text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
                                {pageTitle}
                            </h1>
                            <p className="max-w-prose text-sm leading-relaxed text-muted-foreground sm:text-base">
                                {pageSubtitle}
                            </p>
                        </div>

                        {canAskQuestion && (
                            <Button
                                asChild
                                className="shrink-0 gap-1.5"
                                data-test="ask-question-link"
                            >
                                <Link href={questionsRoutes.create()} prefetch>
                                    <Plus
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        {t('questions:actions.askQuestion')}
                                    </span>
                                </Link>
                            </Button>
                        )}
                    </div>

                    <Form
                        {...questionsRoutes.indexForm()}
                        options={{ preserveScroll: true }}
                        className="flex flex-col gap-3 sm:flex-row sm:items-center"
                        data-test="questions-search-form"
                    >
                        {({ processing }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="lang"
                                    value={activeCode}
                                />
                                {activeCategorySlug && (
                                    <input
                                        type="hidden"
                                        name="category_slug"
                                        value={activeCategorySlug}
                                    />
                                )}
                                {activeTagSlug && (
                                    <input
                                        type="hidden"
                                        name="tag_slug"
                                        value={activeTagSlug}
                                    />
                                )}
                                {activeSort !== 'latest' && (
                                    <input
                                        type="hidden"
                                        name="sort"
                                        value={activeSort}
                                    />
                                )}

                                <div className="relative flex-1">
                                    <Search
                                        className="pointer-events-none absolute inset-s-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <Input
                                        type="search"
                                        name="q"
                                        defaultValue={filters.q ?? ''}
                                        placeholder={searchPlaceholder}
                                        aria-label={searchPlaceholder}
                                        className="h-10 ps-9"
                                        data-test="questions-search-input"
                                    />
                                </div>

                                <div className="flex items-center gap-2">
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        className="h-10 px-5"
                                    >
                                        {t('questions:search.button')}
                                    </Button>

                                    {hasActiveFilters && (
                                        <Button
                                            variant="outline"
                                            className="h-10 gap-1.5"
                                            asChild
                                        >
                                            <Link
                                                href={questionsRoutes.browseUrl(
                                                    { lang: activeCode },
                                                )}
                                                preserveScroll
                                                data-test="clear-filters-link"
                                            >
                                                <X
                                                    className="size-3.5"
                                                    aria-hidden="true"
                                                />
                                                <span>
                                                    {t(
                                                        'questions:search.clearFilters',
                                                    )}
                                                </span>
                                            </Link>
                                        </Button>
                                    )}
                                </div>
                            </>
                        )}
                    </Form>
                </header>

                <div className="grid grid-cols-1 gap-8 lg:grid-cols-12">
                    {/* Taxonomy Sidebar (Categories Tree & Tags) */}
                    <aside className="flex flex-col gap-6 lg:col-span-4">
                        <section
                            className="flex flex-col gap-3 rounded-xl border border-border bg-card p-5"
                            aria-labelledby="categories-filter-heading"
                        >
                            <div className="flex items-center gap-2">
                                <FolderTree
                                    className="size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <h2
                                    id="categories-filter-heading"
                                    className="text-sm font-semibold text-foreground"
                                >
                                    {t('categories:heading')}
                                </h2>
                            </div>

                            <nav className="flex flex-col gap-1">
                                <Link
                                    href={buildFilterHref({
                                        category_slug: null,
                                    })}
                                    preserveScroll
                                    className={cn(
                                        'rounded-md px-2.5 py-1.5 text-sm transition-colors',
                                        activeCategorySlug === null
                                            ? 'bg-secondary font-medium text-secondary-foreground'
                                            : 'text-muted-foreground hover:bg-accent hover:text-accent-foreground',
                                    )}
                                >
                                    {t('categories:allCategories')}
                                </Link>

                                {categories.map((category) => {
                                    const isParentActive =
                                        activeCategorySlug === category.slug;

                                    return (
                                        <div
                                            key={category.id}
                                            className="flex flex-col gap-1"
                                        >
                                            <Link
                                                href={buildFilterHref({
                                                    category_slug:
                                                        isParentActive
                                                            ? null
                                                            : category.slug,
                                                })}
                                                preserveScroll
                                                className={cn(
                                                    'rounded-md px-2.5 py-1.5 text-sm transition-colors',
                                                    isParentActive
                                                        ? 'bg-secondary font-semibold text-secondary-foreground'
                                                        : 'text-foreground/85 hover:bg-accent hover:text-accent-foreground',
                                                )}
                                                data-test={`category-filter-${category.slug}`}
                                            >
                                                {category.name ?? category.slug}
                                            </Link>

                                            {category.children.length > 0 && (
                                                <div className="ms-3 flex flex-col gap-0.5 border-s border-border ps-3">
                                                    {category.children.map(
                                                        (child) => {
                                                            const isChildActive =
                                                                activeCategorySlug ===
                                                                child.slug;

                                                            return (
                                                                <Link
                                                                    key={
                                                                        child.id
                                                                    }
                                                                    href={buildFilterHref(
                                                                        {
                                                                            category_slug:
                                                                                isChildActive
                                                                                    ? null
                                                                                    : child.slug,
                                                                        },
                                                                    )}
                                                                    preserveScroll
                                                                    className={cn(
                                                                        'rounded-md px-2 py-1 text-xs transition-colors',
                                                                        isChildActive
                                                                            ? 'bg-secondary font-semibold text-secondary-foreground'
                                                                            : 'text-muted-foreground hover:bg-accent hover:text-accent-foreground',
                                                                    )}
                                                                    data-test={`category-filter-${child.slug}`}
                                                                >
                                                                    {child.name ??
                                                                        child.slug}
                                                                </Link>
                                                            );
                                                        },
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
                            </nav>
                        </section>

                        {tags.length > 0 && (
                            <section
                                className="flex flex-col gap-3 rounded-xl border border-border bg-card p-5"
                                aria-labelledby="tags-filter-heading"
                            >
                                <div className="flex items-center gap-2">
                                    <TagIcon
                                        className="size-4 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <h2
                                        id="tags-filter-heading"
                                        className="text-sm font-semibold text-foreground"
                                    >
                                        {t('questions:tags.heading')}
                                    </h2>
                                </div>

                                <div className="flex flex-wrap gap-1.5">
                                    {tags.map((tag) => {
                                        const isTagActive =
                                            activeTagSlug === tag.slug;

                                        return (
                                            <Badge
                                                key={tag.id}
                                                variant={
                                                    isTagActive
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                asChild
                                            >
                                                <Link
                                                    href={buildFilterHref({
                                                        tag_slug: isTagActive
                                                            ? null
                                                            : tag.slug,
                                                    })}
                                                    preserveScroll
                                                    data-test={`tag-filter-${tag.slug}`}
                                                >
                                                    #{tag.name ?? tag.slug}
                                                </Link>
                                            </Badge>
                                        );
                                    })}
                                </div>
                            </section>
                        )}
                    </aside>

                    {/* Results Stream & Sort Toolbar */}
                    <section className="flex flex-col gap-5 lg:col-span-8">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <p className="text-sm font-medium text-muted-foreground">
                                {t('questions:results.summary', {
                                    count: questions.meta.total,
                                })}
                            </p>

                            <div className="flex items-center gap-1.5">
                                <ArrowUpDown
                                    className="size-3.5 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <span className="text-xs text-muted-foreground">
                                    {t('common:sort.label')}:
                                </span>
                                <div className="inline-flex rounded-md border border-border p-0.5">
                                    <Link
                                        href={buildFilterHref({
                                            sort: 'latest',
                                        })}
                                        preserveScroll
                                        className={cn(
                                            'rounded px-2.5 py-1 text-xs font-medium transition-colors',
                                            activeSort === 'latest'
                                                ? 'bg-secondary text-secondary-foreground'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        {t('common:sort.latest')}
                                    </Link>
                                    <Link
                                        href={buildFilterHref({
                                            sort: 'oldest',
                                        })}
                                        preserveScroll
                                        className={cn(
                                            'rounded px-2.5 py-1 text-xs font-medium transition-colors',
                                            activeSort === 'oldest'
                                                ? 'bg-secondary text-secondary-foreground'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        {t('common:sort.oldest')}
                                    </Link>
                                </div>
                            </div>
                        </div>

                        {questions.data.length === 0 ? (
                            <div
                                className="flex flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-border bg-card/50 px-6 py-14 text-center"
                                data-test="questions-empty-state"
                            >
                                <BookOpenText
                                    className="size-8 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <h3 className="text-base font-semibold text-foreground">
                                    {t('questions:empty.title')}
                                </h3>
                                <p className="max-w-md text-sm leading-relaxed text-muted-foreground">
                                    {t('questions:empty.description')}
                                </p>
                            </div>
                        ) : (
                            <div className="flex flex-col gap-4">
                                {questions.data.map((question) => {
                                    const translation = question.translation;
                                    const itemLang =
                                        translation?.language?.code ??
                                        activeCode;
                                    const itemDir = getLocaleDirection(
                                        itemLang,
                                        translation?.language?.direction ??
                                            activeDirection,
                                    );
                                    const matchedVectors =
                                        question.matched_vectors ?? [];

                                    return (
                                        <article
                                            key={question.id}
                                            className="flex flex-col gap-3 rounded-xl border border-border bg-card p-5 transition-colors hover:border-foreground/25"
                                            data-test={`question-card-${question.id}`}
                                        >
                                            <div
                                                className="flex flex-col gap-2"
                                                lang={itemLang}
                                                dir={itemDir}
                                            >
                                                <h2 className="text-lg leading-snug font-semibold text-foreground">
                                                    <Link
                                                        href={questionsRoutes.detailUrl(
                                                            question.id,
                                                            activeCode,
                                                        )}
                                                        prefetch
                                                        className="underline-offset-4 hover:underline focus-visible:underline focus-visible:outline-none"
                                                    >
                                                        {translation?.title ??
                                                            `#${question.id}`}
                                                    </Link>
                                                </h2>

                                                {translation?.body && (
                                                    <p className="max-w-prose text-sm leading-relaxed text-muted-foreground">
                                                        {formatExcerpt(
                                                            translation.body,
                                                        )}
                                                    </p>
                                                )}
                                            </div>

                                            <footer className="flex flex-wrap items-center justify-between gap-2 pt-1 text-xs text-muted-foreground">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    {question.author && (
                                                        <span>
                                                            {t(
                                                                'common:attribution.byAuthor',
                                                                {
                                                                    name: question
                                                                        .author
                                                                        .name,
                                                                },
                                                            )}
                                                        </span>
                                                    )}
                                                    {translation?.language && (
                                                        <Badge
                                                            variant="secondary"
                                                            className="text-[11px] font-medium"
                                                            lang={
                                                                translation
                                                                    .language
                                                                    .code
                                                            }
                                                            dir={getLocaleDirection(
                                                                translation
                                                                    .language
                                                                    .code,
                                                                translation
                                                                    .language
                                                                    .direction,
                                                            )}
                                                        >
                                                            {resolveLocaleDisplayName(
                                                                translation
                                                                    .language
                                                                    .code,
                                                                locale?.available,
                                                            )}
                                                        </Badge>
                                                    )}
                                                </div>

                                                {matchedVectors.length > 0 && (
                                                    <div
                                                        className="flex flex-wrap items-center gap-1.5"
                                                        data-test={`matched-vectors-${question.id}`}
                                                    >
                                                        <span>
                                                            {t(
                                                                'questions:search.matchedIn',
                                                            )}
                                                        </span>
                                                        {matchedVectors.map(
                                                            (vector) => (
                                                                <Badge
                                                                    key={vector}
                                                                    variant="outline"
                                                                    className="text-[11px]"
                                                                >
                                                                    {t(
                                                                        `questions:${VECTOR_TRANSLATION_KEYS[vector]}`,
                                                                    )}
                                                                </Badge>
                                                            ),
                                                        )}
                                                    </div>
                                                )}
                                            </footer>
                                        </article>
                                    );
                                })}
                            </div>
                        )}

                        {lastPage > 1 && (
                            <nav
                                className="flex items-center justify-between gap-4 border-t border-border pt-4"
                                aria-label={t(
                                    'common:navigation.paginationAriaLabel',
                                )}
                                data-test="questions-pagination"
                            >
                                {currentPage > 1 ? (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link
                                            href={buildFilterHref({
                                                page: currentPage - 1,
                                            })}
                                            preserveScroll
                                        >
                                            <PrevIcon
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            <span>
                                                {t(
                                                    'questions:pagination.previous',
                                                )}
                                            </span>
                                        </Link>
                                    </Button>
                                ) : (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled
                                    >
                                        <PrevIcon
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>
                                            {t('questions:pagination.previous')}
                                        </span>
                                    </Button>
                                )}

                                <span className="text-xs font-medium text-muted-foreground tabular-nums">
                                    {t('questions:pagination.pageIndicator', {
                                        current: currentPage,
                                        last: lastPage,
                                    })}
                                </span>

                                {currentPage < lastPage ? (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link
                                            href={buildFilterHref({
                                                page: currentPage + 1,
                                            })}
                                            preserveScroll
                                        >
                                            <span>
                                                {t('questions:pagination.next')}
                                            </span>
                                            <NextIcon
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        </Link>
                                    </Button>
                                ) : (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled
                                    >
                                        <span>
                                            {t('questions:pagination.next')}
                                        </span>
                                        <NextIcon
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </Button>
                                )}
                            </nav>
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}

QuestionsIndexPage.layout = {
    breadcrumbs: [
        {
            title: 'Questions',
            href: questionsRoutes.index(),
        },
    ],
};
