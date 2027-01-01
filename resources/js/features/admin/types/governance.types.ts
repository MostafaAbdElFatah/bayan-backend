export type PaginatedResource<TItem> = {
    data: TItem[];
    links?: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta?: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
};

export type AdminLanguageItem = {
    id: number;
    code: string;
    name: string;
    direction: 'rtl' | 'ltr';
    is_active: boolean;
    is_default: boolean;
};

export type CategoryTranslationItem = {
    id: number;
    language_id: number;
    name: string;
    description: string | null;
    status: string;
};

export type AdminCategoryItem = {
    id: number;
    parent_id: number | null;
    type: 1 | 2;
    slug: string;
    name: string | null;
    description: string | null;
    translations: CategoryTranslationItem[];
};

export type TagTranslationItem = {
    id: number;
    language_id: number;
    name: string;
    status: string;
};

export type AdminTagItem = {
    id: number;
    slug: string;
    name: string | null;
    translations: TagTranslationItem[];
};

export type RelatedQuestionPairItem = {
    question_id: number;
    question_title: string | null;
    related_question_id: number;
    related_question_title: string | null;
};

export type QuestionLinkOption = {
    id: number;
    title: string;
    status: string;
};

export type TaxonomyCapabilities = {
    canManageLanguages: boolean;
    canManageCategories: boolean;
    canManageTags: boolean;
    canManageRelatedQuestions: boolean;
};

export type TaxonomyManagementPageProps = {
    languages: AdminLanguageItem[];
    categories: AdminCategoryItem[];
    tags: AdminTagItem[];
    relatedQuestions: RelatedQuestionPairItem[];
    questionOptions: QuestionLinkOption[];
    capabilities: TaxonomyCapabilities;
};

export type AdminUserItem = {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    is_anonymized: boolean;
    email_verified_at: string | null;
    roles: string[];
    direct_permissions: string[];
    permissions: string[];
    created_at: string | null;
};

export type AssignableRoleOption = {
    id: number;
    name: string;
    is_system: boolean;
    grants_roles_manage: boolean;
};

export type PermissionCatalogItem = {
    name: string;
    domain: string;
    label: string;
};

export type UserGovernanceFilters = {
    q: string | null;
    role: string | null;
    is_active: boolean | null;
};

export type UserGovernanceCapabilities = {
    isSuperAdmin: boolean;
    canManageDirectPermissions: boolean;
};

export type UserManagementPageProps = {
    users: PaginatedResource<AdminUserItem>;
    availableRoles: AssignableRoleOption[];
    availablePermissions: PermissionCatalogItem[];
    filters: UserGovernanceFilters;
    capabilities: UserGovernanceCapabilities;
};

export type AdminRoleItem = {
    id: number;
    name: string;
    guard_name: string;
    is_system: boolean;
    permissions: string[];
    users_count?: number;
};

export type RoleManagementPageProps = {
    roles: AdminRoleItem[];
    permissions: PermissionCatalogItem[];
};
