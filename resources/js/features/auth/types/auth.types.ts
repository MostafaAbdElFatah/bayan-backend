import type { ReactNode } from 'react';

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};

export type AuthLayoutProps = {
    children?: ReactNode;
    name?: string;
    title?: string;
    description?: string;
};

export type ManagePasskeysProps = {
    canManagePasskeys?: boolean;
    passkeys?: Passkey[];
};

export type ManageTwoFactorProps = {
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
};

export type LoginPageProps = {
    status?: string;
    canResetPassword: boolean;
};

export type RegisterPageProps = {
    passwordRules: string;
};

export type ResetPasswordPageProps = {
    token: string;
    email: string;
    passwordRules: string;
};

export type SecurityPageProps = {
    passwordRules: string;
} & ManagePasskeysProps &
    ManageTwoFactorProps;
