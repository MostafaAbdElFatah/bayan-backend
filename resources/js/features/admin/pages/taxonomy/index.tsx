import { Head, router, setLayoutProps } from '@inertiajs/react';
import {
    FolderTree,
    Globe,
    Link2,
    Lock,
    Pencil,
    Plus,
    Tags,
    Trash2,
    X,
} from 'lucide-react';
import { type FormEvent, useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Badge } from '@/shared/components/ui/badge/badge';
import { Button } from '@/shared/components/ui/button/button';
import { Input } from '@/shared/components/ui/input/input';
import { Label } from '@/shared/components/ui/label/label';
import { cn } from '@/shared/lib/utils';
import type { BreadcrumbItem } from '@/shared/types';
import {
    governanceRoutes,
    sendGovernanceRequest,
} from '../../api/governance-api';
import type {
    AdminCategoryItem,
    AdminTagItem,
    TaxonomyManagementPageProps,
} from '../../types/governance.types';

type TaxonomyTabKey = 'languages' | 'categories' | 'tags' | 'related';

export default function TaxonomyManagementPage({
    languages,
    categories,
    tags,
    relatedQuestions,
    questionOptions,
    capabilities,
}: TaxonomyManagementPageProps) {
    const { t } = useTranslation('common');
    const pageTitle = t('governance.taxonomy.pageTitle');

    const availableTabs = useMemo<TaxonomyTabKey[]>(() => {
        const tabs: TaxonomyTabKey[] = [];
        if (capabilities.canManageLanguages) {
            tabs.push('languages');
        }
        if (capabilities.canManageCategories) {
            tabs.push('categories');
        }
        if (capabilities.canManageTags) {
            tabs.push('tags');
        }
        if (capabilities.canManageRelatedQuestions) {
            tabs.push('related');
        }
        return tabs;
    }, [capabilities]);

    const [activeTab, setActiveTab] = useState<TaxonomyTabKey>(
        availableTabs[0] ?? 'languages',
    );
    const [busy, setBusy] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    const activeLanguages = useMemo(
        () => languages.filter((item) => item.is_active),
        [languages],
    );

    // Language creation form state
    const [langCode, setLangCode] = useState('');
    const [langName, setLangName] = useState('');
    const [langDirection, setLangDirection] = useState<'rtl' | 'ltr'>('ltr');
    const [langMakeDefault, setLangMakeDefault] = useState(false);

    // Category creation form state
    const [categorySlug, setCategorySlug] = useState('');
    const [categoryType, setCategoryType] = useState<1 | 2>(1);
    const [categoryParentId, setCategoryParentId] = useState<string>('');
    const [categoryNames, setCategoryNames] = useState<Record<number, string>>(
        {},
    );
    const [categoryDescriptions, setCategoryDescriptions] = useState<
        Record<number, string>
    >({});

    // Tag creation form state
    const [tagSlug, setTagSlug] = useState('');
    const [tagNames, setTagNames] = useState<Record<number, string>>({});

    // Related Question form state
    const [sourceQuestionId, setSourceQuestionId] = useState<string>('');
    const [targetQuestionId, setTargetQuestionId] = useState<string>('');

    // Inline Category edit state
    const [editingCategoryId, setEditingCategoryId] = useState<number | null>(
        null,
    );
    const [editCategorySlug, setEditCategorySlug] = useState('');
    const [editCategoryParentId, setEditCategoryParentId] =
        useState<string>('');
    const [editCategoryNames, setEditCategoryNames] = useState<
        Record<number, string>
    >({});
    const [editCategoryDescriptions, setEditCategoryDescriptions] = useState<
        Record<number, string>
    >({});

    // Inline Tag edit state
    const [editingTagId, setEditingTagId] = useState<number | null>(null);
    const [editTagSlug, setEditTagSlug] = useState('');
    const [editTagNames, setEditTagNames] = useState<Record<number, string>>(
        {},
    );

    useEffect(() => {
        setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
            breadcrumbs: [
                {
                    title: pageTitle,
                    href: governanceRoutes.taxonomyPage(),
                },
            ],
        });
    }, [pageTitle]);

    const candidateParentCategories = useMemo(
        () => categories.filter((item) => item.type === categoryType),
        [categories, categoryType],
    );

    async function runMutation(action: () => Promise<unknown>): Promise<void> {
        setBusy(true);
        setErrorMessage(null);

        try {
            await action();
            router.reload();
        } catch (error: unknown) {
            const message =
                error instanceof Error ? error.message : 'Request failed';
            setErrorMessage(message);
        } finally {
            setBusy(false);
        }
    }

    function handleCreateLanguage(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        void runMutation(async () => {
            await sendGovernanceRequest(governanceRoutes.storeLanguage(), {
                code: langCode,
                name: langName,
                direction: langDirection,
                is_active: true,
                is_default: langMakeDefault,
            });
            setLangCode('');
            setLangName('');
            setLangMakeDefault(false);
        });
    }

    function handleCreateCategory(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        const translations = activeLanguages
            .filter((lang) => (categoryNames[lang.id] ?? '').trim() !== '')
            .map((lang) => ({
                language_id: lang.id,
                name: (categoryNames[lang.id] ?? '').trim(),
                description:
                    (categoryDescriptions[lang.id] ?? '').trim() || null,
            }));

        void runMutation(async () => {
            await sendGovernanceRequest(governanceRoutes.storeCategory(), {
                slug: categorySlug,
                type: categoryType,
                parent_id:
                    categoryParentId !== '' ? Number(categoryParentId) : null,
                translations,
            });
            setCategorySlug('');
            setCategoryParentId('');
            setCategoryNames({});
            setCategoryDescriptions({});
        });
    }

    function handleCreateTag(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        const translations = activeLanguages
            .filter((lang) => (tagNames[lang.id] ?? '').trim() !== '')
            .map((lang) => ({
                language_id: lang.id,
                name: (tagNames[lang.id] ?? '').trim(),
            }));

        void runMutation(async () => {
            await sendGovernanceRequest(governanceRoutes.storeTag(), {
                slug: tagSlug,
                translations,
            });
            setTagSlug('');
            setTagNames({});
        });
    }

    function startEditCategory(category: AdminCategoryItem): void {
        const names: Record<number, string> = {};
        const descriptions: Record<number, string> = {};

        for (const tr of category.translations) {
            names[tr.language_id] = tr.name;
            descriptions[tr.language_id] = tr.description ?? '';
        }

        setEditingCategoryId(category.id);
        setEditCategorySlug(category.slug);
        setEditCategoryParentId(
            category.parent_id !== null ? String(category.parent_id) : '',
        );
        setEditCategoryNames(names);
        setEditCategoryDescriptions(descriptions);
    }

    function handleUpdateCategory(
        event: FormEvent<HTMLFormElement>,
        categoryId: number,
    ): void {
        event.preventDefault();

        const translations = activeLanguages
            .filter((lang) => (editCategoryNames[lang.id] ?? '').trim() !== '')
            .map((lang) => ({
                language_id: lang.id,
                name: (editCategoryNames[lang.id] ?? '').trim(),
                description:
                    (editCategoryDescriptions[lang.id] ?? '').trim() || null,
            }));

        void runMutation(async () => {
            await sendGovernanceRequest(
                governanceRoutes.updateCategory(categoryId),
                {
                    slug: editCategorySlug,
                    parent_id:
                        editCategoryParentId !== ''
                            ? Number(editCategoryParentId)
                            : null,
                    ...(translations.length > 0 ? { translations } : {}),
                },
            );
            setEditingCategoryId(null);
        });
    }

    function startEditTag(tag: AdminTagItem): void {
        const names: Record<number, string> = {};

        for (const tr of tag.translations) {
            names[tr.language_id] = tr.name;
        }

        setEditingTagId(tag.id);
        setEditTagSlug(tag.slug);
        setEditTagNames(names);
    }

    function handleUpdateTag(
        event: FormEvent<HTMLFormElement>,
        tagId: number,
    ): void {
        event.preventDefault();

        const translations = activeLanguages
            .filter((lang) => (editTagNames[lang.id] ?? '').trim() !== '')
            .map((lang) => ({
                language_id: lang.id,
                name: (editTagNames[lang.id] ?? '').trim(),
            }));

        void runMutation(async () => {
            await sendGovernanceRequest(governanceRoutes.updateTag(tagId), {
                slug: editTagSlug,
                ...(translations.length > 0 ? { translations } : {}),
            });
            setEditingTagId(null);
        });
    }

    function handleLinkRelated(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        if (!sourceQuestionId || !targetQuestionId) {
            return;
        }

        void runMutation(async () => {
            await sendGovernanceRequest(
                governanceRoutes.linkRelatedQuestions({
                    question: Number(sourceQuestionId),
                    relatedQuestion: Number(targetQuestionId),
                }),
            );
            setSourceQuestionId('');
            setTargetQuestionId('');
        });
    }

    return (
        <>
            <Head title={pageTitle} />

            <div className="mx-auto flex w-full max-w-6xl flex-col gap-8 px-4 py-8 sm:px-6 lg:px-8">
                <header className="flex flex-col gap-2">
                    <h1 className="text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
                        {pageTitle}
                    </h1>
                    <p className="max-w-3xl text-sm text-muted-foreground">
                        {t('governance.taxonomy.pageSubtitle')}
                    </p>
                </header>

                {/* Permission-Scoped Tabs */}
                <div
                    className="flex flex-wrap items-center gap-2 border-b border-border pb-3"
                    role="tablist"
                    data-test="taxonomy-management-tabs"
                >
                    {availableTabs.map((tab) => (
                        <button
                            key={tab}
                            type="button"
                            role="tab"
                            aria-selected={activeTab === tab}
                            onClick={() => setActiveTab(tab)}
                            className={cn(
                                'inline-flex items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-xs font-medium transition-colors',
                                activeTab === tab
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-card text-foreground hover:bg-accent',
                            )}
                            data-test={`taxonomy-tab-${tab}`}
                        >
                            {tab === 'languages' && (
                                <Globe
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                            )}
                            {tab === 'categories' && (
                                <FolderTree
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                            )}
                            {tab === 'tags' && (
                                <Tags className="size-3.5" aria-hidden="true" />
                            )}
                            {tab === 'related' && (
                                <Link2
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                            )}
                            <span>{t(`governance.taxonomy.tabs.${tab}`)}</span>
                        </button>
                    ))}
                </div>

                {errorMessage && (
                    <div
                        role="alert"
                        className="rounded-xl border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm text-destructive"
                        data-test="taxonomy-error-banner"
                    >
                        {errorMessage}
                    </div>
                )}

                {/* TAB 1: LANGUAGES */}
                {activeTab === 'languages' &&
                    capabilities.canManageLanguages && (
                        <section
                            className="grid grid-cols-1 gap-6 lg:grid-cols-3"
                            data-test="taxonomy-languages-panel"
                        >
                            <form
                                onSubmit={handleCreateLanguage}
                                className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5"
                                data-test="create-language-form"
                            >
                                <h2 className="text-base font-semibold text-foreground">
                                    {t(
                                        'governance.taxonomy.languages.createHeading',
                                    )}
                                </h2>

                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="lang-code">
                                        {t(
                                            'governance.taxonomy.languages.codeLabel',
                                        )}
                                    </Label>
                                    <Input
                                        id="lang-code"
                                        dir="ltr"
                                        value={langCode}
                                        onChange={(e) =>
                                            setLangCode(e.target.value)
                                        }
                                        placeholder="fr"
                                        maxLength={10}
                                        required
                                    />
                                </div>

                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="lang-name">
                                        {t(
                                            'governance.taxonomy.languages.nameLabel',
                                        )}
                                    </Label>
                                    <Input
                                        id="lang-name"
                                        dir="auto"
                                        value={langName}
                                        onChange={(e) =>
                                            setLangName(e.target.value)
                                        }
                                        placeholder="Français"
                                        maxLength={100}
                                        required
                                    />
                                </div>

                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="lang-direction">
                                        {t(
                                            'governance.taxonomy.languages.directionLabel',
                                        )}
                                    </Label>
                                    <select
                                        id="lang-direction"
                                        value={langDirection}
                                        onChange={(e) =>
                                            setLangDirection(
                                                e.target.value as 'rtl' | 'ltr',
                                            )
                                        }
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm text-foreground"
                                    >
                                        <option value="rtl">RTL</option>
                                        <option value="ltr">LTR</option>
                                    </select>
                                </div>

                                <label className="flex items-center gap-2 text-xs text-foreground">
                                    <input
                                        type="checkbox"
                                        checked={langMakeDefault}
                                        onChange={(e) =>
                                            setLangMakeDefault(e.target.checked)
                                        }
                                    />
                                    <span>
                                        {t(
                                            'governance.taxonomy.languages.makeDefaultLabel',
                                        )}
                                    </span>
                                </label>

                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={busy}
                                    className="gap-1.5"
                                >
                                    <Plus
                                        className="size-3.5"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        {busy
                                            ? t('governance.common.saving')
                                            : t(
                                                  'governance.taxonomy.languages.createButton',
                                              )}
                                    </span>
                                </Button>
                            </form>

                            <ul className="flex flex-col gap-3 lg:col-span-2">
                                {languages.map((lang) => (
                                    <li
                                        key={lang.id}
                                        className="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-border bg-card p-4"
                                        data-test={`language-row-${lang.code}`}
                                    >
                                        <div className="flex flex-col gap-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span
                                                    dir="auto"
                                                    className="text-sm font-semibold text-foreground"
                                                >
                                                    {lang.name}
                                                </span>
                                                <Badge variant="outline">
                                                    {lang.code.toUpperCase()} ·{' '}
                                                    {lang.direction.toUpperCase()}
                                                </Badge>
                                                <Badge
                                                    variant={
                                                        lang.is_active
                                                            ? 'secondary'
                                                            : 'outline'
                                                    }
                                                >
                                                    {lang.is_active
                                                        ? t(
                                                              'governance.common.active',
                                                          )
                                                        : t(
                                                              'governance.common.inactive',
                                                          )}
                                                </Badge>
                                                {lang.is_default && (
                                                    <Badge
                                                        variant="default"
                                                        className="gap-1"
                                                        data-test={`language-default-badge-${lang.code}`}
                                                    >
                                                        <Lock
                                                            className="size-3"
                                                            aria-hidden="true"
                                                        />
                                                        <span>
                                                            {t(
                                                                'governance.common.defaultBadge',
                                                            )}
                                                        </span>
                                                    </Badge>
                                                )}
                                            </div>

                                            {lang.is_default && (
                                                <span className="text-xs text-muted-foreground">
                                                    {t(
                                                        'governance.taxonomy.languages.defaultLockedHint',
                                                    )}
                                                </span>
                                            )}
                                        </div>

                                        <div className="flex flex-wrap items-center gap-2">
                                            {!lang.is_default && (
                                                <>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            void runMutation(
                                                                () =>
                                                                    sendGovernanceRequest(
                                                                        governanceRoutes.setDefaultLanguage(
                                                                            lang.id,
                                                                        ),
                                                                    ),
                                                            )
                                                        }
                                                        data-test={`set-default-language-${lang.code}`}
                                                    >
                                                        {t(
                                                            'governance.taxonomy.languages.setDefaultButton',
                                                        )}
                                                    </Button>

                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            void runMutation(
                                                                () =>
                                                                    sendGovernanceRequest(
                                                                        governanceRoutes.updateLanguage(
                                                                            lang.id,
                                                                        ),
                                                                        {
                                                                            is_active:
                                                                                !lang.is_active,
                                                                        },
                                                                    ),
                                                            )
                                                        }
                                                        data-test={`toggle-language-active-${lang.code}`}
                                                    >
                                                        {lang.is_active
                                                            ? t(
                                                                  'governance.taxonomy.languages.deactivateButton',
                                                              )
                                                            : t(
                                                                  'governance.taxonomy.languages.activateButton',
                                                              )}
                                                    </Button>

                                                    <Button
                                                        type="button"
                                                        variant="destructive"
                                                        size="sm"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            void runMutation(
                                                                () =>
                                                                    sendGovernanceRequest(
                                                                        governanceRoutes.destroyLanguage(
                                                                            lang.id,
                                                                        ),
                                                                    ),
                                                            )
                                                        }
                                                        data-test={`delete-language-${lang.code}`}
                                                    >
                                                        <Trash2
                                                            className="size-3.5"
                                                            aria-hidden="true"
                                                        />
                                                    </Button>
                                                </>
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                {/* TAB 2: CATEGORIES */}
                {activeTab === 'categories' &&
                    capabilities.canManageCategories && (
                        <section
                            className="grid grid-cols-1 gap-6 lg:grid-cols-3"
                            data-test="taxonomy-categories-panel"
                        >
                            <form
                                onSubmit={handleCreateCategory}
                                className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5"
                                data-test="create-category-form"
                            >
                                <h2 className="text-base font-semibold text-foreground">
                                    {t(
                                        'governance.taxonomy.categories.createHeading',
                                    )}
                                </h2>

                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="cat-slug">
                                        {t(
                                            'governance.taxonomy.categories.slugLabel',
                                        )}
                                    </Label>
                                    <Input
                                        id="cat-slug"
                                        dir="ltr"
                                        value={categorySlug}
                                        onChange={(e) =>
                                            setCategorySlug(e.target.value)
                                        }
                                        placeholder="epistemology"
                                        required
                                    />
                                </div>

                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="cat-type">
                                        {t(
                                            'governance.taxonomy.categories.typeLabel',
                                        )}
                                    </Label>
                                    <select
                                        id="cat-type"
                                        value={categoryType}
                                        onChange={(e) => {
                                            setCategoryType(
                                                Number(e.target.value) as 1 | 2,
                                            );
                                            setCategoryParentId('');
                                        }}
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm text-foreground"
                                    >
                                        <option value={1}>
                                            {t(
                                                'governance.taxonomy.categories.typeQuestion',
                                            )}
                                        </option>
                                        <option value={2}>
                                            {t(
                                                'governance.taxonomy.categories.typeAnswer',
                                            )}
                                        </option>
                                    </select>
                                </div>

                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="cat-parent">
                                        {t(
                                            'governance.taxonomy.categories.parentLabel',
                                        )}
                                    </Label>
                                    <select
                                        id="cat-parent"
                                        value={categoryParentId}
                                        onChange={(e) =>
                                            setCategoryParentId(e.target.value)
                                        }
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm text-foreground"
                                    >
                                        <option value="">
                                            {t(
                                                'governance.taxonomy.categories.rootOption',
                                            )}
                                        </option>
                                        {candidateParentCategories.map(
                                            (parent) => (
                                                <option
                                                    key={parent.id}
                                                    value={parent.id}
                                                >
                                                    {parent.name ?? parent.slug}{' '}
                                                    ({parent.slug})
                                                </option>
                                            ),
                                        )}
                                    </select>
                                </div>

                                {activeLanguages.map((lang) => (
                                    <div
                                        key={lang.id}
                                        className="flex flex-col gap-1.5 rounded-lg border border-border/70 p-3"
                                    >
                                        <span className="text-xs font-medium text-muted-foreground">
                                            {lang.name} (
                                            {lang.code.toUpperCase()})
                                        </span>
                                        <Input
                                            dir={lang.direction}
                                            value={categoryNames[lang.id] ?? ''}
                                            onChange={(e) =>
                                                setCategoryNames((prev) => ({
                                                    ...prev,
                                                    [lang.id]: e.target.value,
                                                }))
                                            }
                                            placeholder={t(
                                                'governance.taxonomy.categories.translationNamePlaceholder',
                                            )}
                                        />
                                        <Input
                                            dir={lang.direction}
                                            value={
                                                categoryDescriptions[lang.id] ??
                                                ''
                                            }
                                            onChange={(e) =>
                                                setCategoryDescriptions(
                                                    (prev) => ({
                                                        ...prev,
                                                        [lang.id]:
                                                            e.target.value,
                                                    }),
                                                )
                                            }
                                            placeholder={t(
                                                'governance.taxonomy.categories.translationDescPlaceholder',
                                            )}
                                        />
                                    </div>
                                ))}

                                <Button type="submit" size="sm" disabled={busy}>
                                    {t(
                                        'governance.taxonomy.categories.createButton',
                                    )}
                                </Button>
                            </form>

                            <div className="flex flex-col gap-3 lg:col-span-2">
                                {categories.length === 0 ? (
                                    <p className="rounded-xl border border-dashed border-border p-6 text-sm text-muted-foreground">
                                        {t(
                                            'governance.taxonomy.categories.empty',
                                        )}
                                    </p>
                                ) : (
                                    <ul className="flex flex-col gap-3">
                                        {categories.map((cat) => {
                                            const isEditing =
                                                editingCategoryId === cat.id;
                                            const validParentOptions =
                                                categories.filter(
                                                    (item) =>
                                                        item.type ===
                                                            cat.type &&
                                                        item.id !== cat.id,
                                                );

                                            return (
                                                <li
                                                    key={cat.id}
                                                    className="flex flex-col gap-3 rounded-xl border border-border bg-card p-4"
                                                    data-test={`category-row-${cat.slug}`}
                                                >
                                                    <div className="flex flex-wrap items-center justify-between gap-4">
                                                        <div className="flex flex-col gap-1">
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <span
                                                                    dir="auto"
                                                                    className="text-sm font-semibold text-foreground"
                                                                >
                                                                    {cat.name ??
                                                                        cat.slug}
                                                                </span>
                                                                <Badge variant="outline">
                                                                    {cat.slug}
                                                                </Badge>
                                                                <Badge variant="secondary">
                                                                    {cat.type ===
                                                                    1
                                                                        ? t(
                                                                              'governance.taxonomy.categories.typeQuestion',
                                                                          )
                                                                        : t(
                                                                              'governance.taxonomy.categories.typeAnswer',
                                                                          )}
                                                                </Badge>
                                                                {cat.parent_id !==
                                                                    null && (
                                                                    <Badge variant="outline">
                                                                        #
                                                                        {
                                                                            cat.parent_id
                                                                        }
                                                                    </Badge>
                                                                )}
                                                            </div>
                                                        </div>

                                                        <div className="flex items-center gap-2">
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                disabled={busy}
                                                                onClick={() =>
                                                                    isEditing
                                                                        ? setEditingCategoryId(
                                                                              null,
                                                                          )
                                                                        : startEditCategory(
                                                                              cat,
                                                                          )
                                                                }
                                                                data-test={`edit-category-${cat.slug}`}
                                                            >
                                                                {isEditing ? (
                                                                    <X
                                                                        className="size-3.5"
                                                                        aria-hidden="true"
                                                                    />
                                                                ) : (
                                                                    <Pencil
                                                                        className="size-3.5"
                                                                        aria-hidden="true"
                                                                    />
                                                                )}
                                                            </Button>

                                                            <Button
                                                                type="button"
                                                                variant="destructive"
                                                                size="sm"
                                                                disabled={busy}
                                                                onClick={() =>
                                                                    void runMutation(
                                                                        () =>
                                                                            sendGovernanceRequest(
                                                                                governanceRoutes.destroyCategory(
                                                                                    cat.id,
                                                                                ),
                                                                            ),
                                                                    )
                                                                }
                                                            >
                                                                <Trash2
                                                                    className="size-3.5"
                                                                    aria-hidden="true"
                                                                />
                                                            </Button>
                                                        </div>
                                                    </div>

                                                    {isEditing && (
                                                        <form
                                                            onSubmit={(event) =>
                                                                handleUpdateCategory(
                                                                    event,
                                                                    cat.id,
                                                                )
                                                            }
                                                            className="flex flex-col gap-3 rounded-lg border border-border/70 bg-muted/20 p-3"
                                                            data-test={`edit-category-form-${cat.slug}`}
                                                        >
                                                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                                <div className="flex flex-col gap-1">
                                                                    <Label
                                                                        htmlFor={`edit-cat-slug-${cat.id}`}
                                                                        className="text-xs"
                                                                    >
                                                                        {t(
                                                                            'governance.taxonomy.categories.slugLabel',
                                                                        )}
                                                                    </Label>
                                                                    <Input
                                                                        id={`edit-cat-slug-${cat.id}`}
                                                                        dir="ltr"
                                                                        value={
                                                                            editCategorySlug
                                                                        }
                                                                        onChange={(
                                                                            e,
                                                                        ) =>
                                                                            setEditCategorySlug(
                                                                                e
                                                                                    .target
                                                                                    .value,
                                                                            )
                                                                        }
                                                                        required
                                                                    />
                                                                </div>

                                                                <div className="flex flex-col gap-1">
                                                                    <Label
                                                                        htmlFor={`edit-cat-parent-${cat.id}`}
                                                                        className="text-xs"
                                                                    >
                                                                        {t(
                                                                            'governance.taxonomy.categories.parentLabel',
                                                                        )}
                                                                    </Label>
                                                                    <select
                                                                        id={`edit-cat-parent-${cat.id}`}
                                                                        value={
                                                                            editCategoryParentId
                                                                        }
                                                                        onChange={(
                                                                            e,
                                                                        ) =>
                                                                            setEditCategoryParentId(
                                                                                e
                                                                                    .target
                                                                                    .value,
                                                                            )
                                                                        }
                                                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm text-foreground"
                                                                    >
                                                                        <option value="">
                                                                            {t(
                                                                                'governance.taxonomy.categories.rootOption',
                                                                            )}
                                                                        </option>
                                                                        {validParentOptions.map(
                                                                            (
                                                                                parent,
                                                                            ) => (
                                                                                <option
                                                                                    key={
                                                                                        parent.id
                                                                                    }
                                                                                    value={
                                                                                        parent.id
                                                                                    }
                                                                                >
                                                                                    {parent.name ??
                                                                                        parent.slug}{' '}
                                                                                    (
                                                                                    {
                                                                                        parent.slug
                                                                                    }
                                                                                    )
                                                                                </option>
                                                                            ),
                                                                        )}
                                                                    </select>
                                                                </div>
                                                            </div>

                                                            <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                                                {activeLanguages.map(
                                                                    (lang) => (
                                                                        <div
                                                                            key={
                                                                                lang.id
                                                                            }
                                                                            className="flex flex-col gap-1.5 rounded-md border border-border/70 bg-card p-2.5"
                                                                        >
                                                                            <span className="text-xs font-medium text-muted-foreground">
                                                                                {
                                                                                    lang.name
                                                                                }{' '}
                                                                                (
                                                                                {lang.code.toUpperCase()}
                                                                                )
                                                                            </span>
                                                                            <Input
                                                                                dir={
                                                                                    lang.direction
                                                                                }
                                                                                value={
                                                                                    editCategoryNames[
                                                                                        lang
                                                                                            .id
                                                                                    ] ??
                                                                                    ''
                                                                                }
                                                                                onChange={(
                                                                                    e,
                                                                                ) =>
                                                                                    setEditCategoryNames(
                                                                                        (
                                                                                            prev,
                                                                                        ) => ({
                                                                                            ...prev,
                                                                                            [lang.id]:
                                                                                                e
                                                                                                    .target
                                                                                                    .value,
                                                                                        }),
                                                                                    )
                                                                                }
                                                                                placeholder={t(
                                                                                    'governance.taxonomy.categories.translationNamePlaceholder',
                                                                                )}
                                                                            />
                                                                            <Input
                                                                                dir={
                                                                                    lang.direction
                                                                                }
                                                                                value={
                                                                                    editCategoryDescriptions[
                                                                                        lang
                                                                                            .id
                                                                                    ] ??
                                                                                    ''
                                                                                }
                                                                                onChange={(
                                                                                    e,
                                                                                ) =>
                                                                                    setEditCategoryDescriptions(
                                                                                        (
                                                                                            prev,
                                                                                        ) => ({
                                                                                            ...prev,
                                                                                            [lang.id]:
                                                                                                e
                                                                                                    .target
                                                                                                    .value,
                                                                                        }),
                                                                                    )
                                                                                }
                                                                                placeholder={t(
                                                                                    'governance.taxonomy.categories.translationDescPlaceholder',
                                                                                )}
                                                                            />
                                                                        </div>
                                                                    ),
                                                                )}
                                                            </div>

                                                            <div className="flex justify-end gap-2">
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="sm"
                                                                    disabled={
                                                                        busy
                                                                    }
                                                                    onClick={() =>
                                                                        setEditingCategoryId(
                                                                            null,
                                                                        )
                                                                    }
                                                                >
                                                                    {t(
                                                                        'governance.common.cancel',
                                                                    )}
                                                                </Button>
                                                                <Button
                                                                    type="submit"
                                                                    size="sm"
                                                                    disabled={
                                                                        busy
                                                                    }
                                                                    data-test={`save-category-${cat.slug}`}
                                                                >
                                                                    {t(
                                                                        'governance.common.save',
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
                            </div>
                        </section>
                    )}

                {/* TAB 3: TAGS */}
                {activeTab === 'tags' && capabilities.canManageTags && (
                    <section
                        className="grid grid-cols-1 gap-6 lg:grid-cols-3"
                        data-test="taxonomy-tags-panel"
                    >
                        <form
                            onSubmit={handleCreateTag}
                            className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5"
                            data-test="create-tag-form"
                        >
                            <h2 className="text-base font-semibold text-foreground">
                                {t('governance.taxonomy.tags.createHeading')}
                            </h2>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="tag-slug">
                                    {t('governance.taxonomy.tags.slugLabel')}
                                </Label>
                                <Input
                                    id="tag-slug"
                                    dir="ltr"
                                    value={tagSlug}
                                    onChange={(e) => setTagSlug(e.target.value)}
                                    placeholder="prophethood"
                                    required
                                />
                            </div>

                            {activeLanguages.map((lang) => (
                                <div
                                    key={lang.id}
                                    className="flex flex-col gap-1.5"
                                >
                                    <Label htmlFor={`tag-name-${lang.id}`}>
                                        {lang.name} ({lang.code.toUpperCase()})
                                    </Label>
                                    <Input
                                        id={`tag-name-${lang.id}`}
                                        dir={lang.direction}
                                        value={tagNames[lang.id] ?? ''}
                                        onChange={(e) =>
                                            setTagNames((prev) => ({
                                                ...prev,
                                                [lang.id]: e.target.value,
                                            }))
                                        }
                                        placeholder={t(
                                            'governance.taxonomy.tags.translationNamePlaceholder',
                                        )}
                                    />
                                </div>
                            ))}

                            <Button type="submit" size="sm" disabled={busy}>
                                {t('governance.taxonomy.tags.createButton')}
                            </Button>
                        </form>

                        <div className="flex flex-col gap-3 lg:col-span-2">
                            {tags.length === 0 ? (
                                <p className="rounded-xl border border-dashed border-border p-6 text-sm text-muted-foreground">
                                    {t('governance.taxonomy.tags.empty')}
                                </p>
                            ) : (
                                <ul className="flex flex-col gap-3">
                                    {tags.map((tag) => {
                                        const isEditing =
                                            editingTagId === tag.id;

                                        return (
                                            <li
                                                key={tag.id}
                                                className="flex flex-col gap-3 rounded-xl border border-border bg-card p-4"
                                                data-test={`tag-row-${tag.slug}`}
                                            >
                                                <div className="flex flex-wrap items-center justify-between gap-4">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span
                                                            dir="auto"
                                                            className="text-sm font-semibold text-foreground"
                                                        >
                                                            {tag.name ??
                                                                tag.slug}
                                                        </span>
                                                        <Badge variant="outline">
                                                            {tag.slug}
                                                        </Badge>
                                                    </div>

                                                    <div className="flex items-center gap-2">
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                isEditing
                                                                    ? setEditingTagId(
                                                                          null,
                                                                      )
                                                                    : startEditTag(
                                                                          tag,
                                                                      )
                                                            }
                                                            data-test={`edit-tag-${tag.slug}`}
                                                        >
                                                            {isEditing ? (
                                                                <X
                                                                    className="size-3.5"
                                                                    aria-hidden="true"
                                                                />
                                                            ) : (
                                                                <Pencil
                                                                    className="size-3.5"
                                                                    aria-hidden="true"
                                                                />
                                                            )}
                                                        </Button>

                                                        <Button
                                                            type="button"
                                                            variant="destructive"
                                                            size="sm"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                void runMutation(
                                                                    () =>
                                                                        sendGovernanceRequest(
                                                                            governanceRoutes.destroyTag(
                                                                                tag.id,
                                                                            ),
                                                                        ),
                                                                )
                                                            }
                                                        >
                                                            <Trash2
                                                                className="size-3.5"
                                                                aria-hidden="true"
                                                            />
                                                        </Button>
                                                    </div>
                                                </div>

                                                {isEditing && (
                                                    <form
                                                        onSubmit={(event) =>
                                                            handleUpdateTag(
                                                                event,
                                                                tag.id,
                                                            )
                                                        }
                                                        className="flex flex-col gap-3 rounded-lg border border-border/70 bg-muted/20 p-3"
                                                        data-test={`edit-tag-form-${tag.slug}`}
                                                    >
                                                        <div className="flex flex-col gap-1">
                                                            <Label
                                                                htmlFor={`edit-tag-slug-${tag.id}`}
                                                                className="text-xs"
                                                            >
                                                                {t(
                                                                    'governance.taxonomy.tags.slugLabel',
                                                                )}
                                                            </Label>
                                                            <Input
                                                                id={`edit-tag-slug-${tag.id}`}
                                                                dir="ltr"
                                                                value={
                                                                    editTagSlug
                                                                }
                                                                onChange={(e) =>
                                                                    setEditTagSlug(
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                required
                                                            />
                                                        </div>

                                                        <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                                            {activeLanguages.map(
                                                                (lang) => (
                                                                    <div
                                                                        key={
                                                                            lang.id
                                                                        }
                                                                        className="flex flex-col gap-1"
                                                                    >
                                                                        <Label
                                                                            htmlFor={`edit-tag-name-${tag.id}-${lang.id}`}
                                                                            className="text-xs"
                                                                        >
                                                                            {
                                                                                lang.name
                                                                            }{' '}
                                                                            (
                                                                            {lang.code.toUpperCase()}
                                                                            )
                                                                        </Label>
                                                                        <Input
                                                                            id={`edit-tag-name-${tag.id}-${lang.id}`}
                                                                            dir={
                                                                                lang.direction
                                                                            }
                                                                            value={
                                                                                editTagNames[
                                                                                    lang
                                                                                        .id
                                                                                ] ??
                                                                                ''
                                                                            }
                                                                            onChange={(
                                                                                e,
                                                                            ) =>
                                                                                setEditTagNames(
                                                                                    (
                                                                                        prev,
                                                                                    ) => ({
                                                                                        ...prev,
                                                                                        [lang.id]:
                                                                                            e
                                                                                                .target
                                                                                                .value,
                                                                                    }),
                                                                                )
                                                                            }
                                                                            placeholder={t(
                                                                                'governance.taxonomy.tags.translationNamePlaceholder',
                                                                            )}
                                                                        />
                                                                    </div>
                                                                ),
                                                            )}
                                                        </div>

                                                        <div className="flex justify-end gap-2">
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                disabled={busy}
                                                                onClick={() =>
                                                                    setEditingTagId(
                                                                        null,
                                                                    )
                                                                }
                                                            >
                                                                {t(
                                                                    'governance.common.cancel',
                                                                )}
                                                            </Button>
                                                            <Button
                                                                type="submit"
                                                                size="sm"
                                                                disabled={busy}
                                                                data-test={`save-tag-${tag.slug}`}
                                                            >
                                                                {t(
                                                                    'governance.common.save',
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
                        </div>
                    </section>
                )}

                {/* TAB 4: RELATED QUESTIONS */}
                {activeTab === 'related' &&
                    capabilities.canManageRelatedQuestions && (
                        <section
                            className="grid grid-cols-1 gap-6 lg:grid-cols-3"
                            data-test="taxonomy-related-panel"
                        >
                            <form
                                onSubmit={handleLinkRelated}
                                className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5"
                                data-test="link-related-questions-form"
                            >
                                <h2 className="text-base font-semibold text-foreground">
                                    {t(
                                        'governance.taxonomy.related.createHeading',
                                    )}
                                </h2>

                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="rel-source">
                                        {t(
                                            'governance.taxonomy.related.sourceQuestionLabel',
                                        )}
                                    </Label>
                                    <select
                                        id="rel-source"
                                        value={sourceQuestionId}
                                        onChange={(e) =>
                                            setSourceQuestionId(e.target.value)
                                        }
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm text-foreground"
                                        required
                                    >
                                        <option value="">
                                            {t(
                                                'governance.taxonomy.related.selectPlaceholder',
                                            )}
                                        </option>
                                        {questionOptions.map((q) => (
                                            <option key={q.id} value={q.id}>
                                                #{q.id} — {q.title}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="rel-target">
                                        {t(
                                            'governance.taxonomy.related.targetQuestionLabel',
                                        )}
                                    </Label>
                                    <select
                                        id="rel-target"
                                        value={targetQuestionId}
                                        onChange={(e) =>
                                            setTargetQuestionId(e.target.value)
                                        }
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm text-foreground"
                                        required
                                    >
                                        <option value="">
                                            {t(
                                                'governance.taxonomy.related.selectPlaceholder',
                                            )}
                                        </option>
                                        {questionOptions
                                            .filter(
                                                (q) =>
                                                    String(q.id) !==
                                                    sourceQuestionId,
                                            )
                                            .map((q) => (
                                                <option key={q.id} value={q.id}>
                                                    #{q.id} — {q.title}
                                                </option>
                                            ))}
                                    </select>
                                </div>

                                <Button type="submit" size="sm" disabled={busy}>
                                    {t(
                                        'governance.taxonomy.related.linkButton',
                                    )}
                                </Button>
                            </form>

                            <div className="flex flex-col gap-3 lg:col-span-2">
                                {relatedQuestions.length === 0 ? (
                                    <p className="rounded-xl border border-dashed border-border p-6 text-sm text-muted-foreground">
                                        {t('governance.taxonomy.related.empty')}
                                    </p>
                                ) : (
                                    <ul className="flex flex-col gap-3">
                                        {relatedQuestions.map((pair) => (
                                            <li
                                                key={`${pair.question_id}-${pair.related_question_id}`}
                                                className="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-border bg-card p-4"
                                                data-test={`related-pair-${pair.question_id}-${pair.related_question_id}`}
                                            >
                                                <div className="flex flex-col gap-1 text-sm">
                                                    <span
                                                        dir="auto"
                                                        className="font-semibold text-foreground"
                                                    >
                                                        #{pair.question_id}{' '}
                                                        {pair.question_title ??
                                                            ''}
                                                    </span>
                                                    <span
                                                        dir="auto"
                                                        className="text-muted-foreground"
                                                    >
                                                        ↔ #
                                                        {
                                                            pair.related_question_id
                                                        }{' '}
                                                        {pair.related_question_title ??
                                                            ''}
                                                    </span>
                                                </div>

                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        void runMutation(() =>
                                                            sendGovernanceRequest(
                                                                governanceRoutes.unlinkRelatedQuestions(
                                                                    {
                                                                        question:
                                                                            pair.question_id,
                                                                        relatedQuestion:
                                                                            pair.related_question_id,
                                                                    },
                                                                ),
                                                            ),
                                                        )
                                                    }
                                                >
                                                    {t(
                                                        'governance.taxonomy.related.unlinkButton',
                                                    )}
                                                </Button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </section>
                    )}
            </div>
        </>
    );
}
