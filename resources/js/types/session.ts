export type SharedLanguage = {
    id: number | null;
    code: string;
    name: string;
    direction: 'rtl' | 'ltr';
    is_default: boolean;
};

export type SharedLocale = {
    active: SharedLanguage;
    available: SharedLanguage[];
};

export type User = {
    id: number | string | null;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    is_active?: boolean;
    roles?: string[];
    permissions?: string[];
    unread_notifications_count?: number;
    two_factor_enabled?: boolean;
    created_at?: string;
    updated_at?: string;
};

export type Auth = {
    user: User | null;
};
