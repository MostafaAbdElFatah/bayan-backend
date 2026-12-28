import type { UrlMethodPair } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import SecurityController from '@/actions/App/Features/Auth/Controllers/SecurityController';
import {
    index as confirmPasskeyOptions,
    store as confirmPasskeyStore,
} from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyConfirmationController';
import { destroy as destroyPasskeyAction } from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyRegistrationController';
import type {
    TwoFactorSecretKey,
    TwoFactorSetupData,
} from '@/features/auth/types/auth.types';
import { home, login, logout, register } from '@/routes';
import { store as loginStore } from '@/routes/login';
import {
    email as passwordEmail,
    request as passwordRequest,
    update as passwordUpdate,
} from '@/routes/password';
import { store as confirmPasswordStore } from '@/routes/password/confirm';
import { store as registerStore } from '@/routes/register';
import { edit as editSecurity } from '@/routes/security';
import {
    confirm as confirmTwoFactor,
    disable as disableTwoFactor,
    enable as enableTwoFactor,
    qrCode as twoFactorQrCode,
    recoveryCodes as twoFactorRecoveryCodes,
    regenerateRecoveryCodes as regenerateTwoFactorRecoveryCodes,
    secretKey as twoFactorSecretKey,
} from '@/routes/two-factor';
import { store as twoFactorLoginStore } from '@/routes/two-factor/login';
import { send as sendVerificationEmail } from '@/routes/verification';

export type HttpSubmitFn = (route: UrlMethodPair) => Promise<unknown>;

export const authRoutes = {
    home,
    login,
    logout,
    register,
    loginForm: loginStore.form,
    registerForm: registerStore.form,
    forgotPasswordForm: passwordEmail.form,
    forgotPasswordLink: passwordRequest,
    resetPasswordForm: passwordUpdate.form,
    confirmPasswordForm: confirmPasswordStore.form,
    resendVerificationForm: sendVerificationEmail.form,
    twoFactorLoginForm: twoFactorLoginStore.form,
    securitySettings: editSecurity,
    updatePasswordForm: SecurityController.update.form,
    enableTwoFactorForm: enableTwoFactor.form,
    disableTwoFactorForm: disableTwoFactor.form,
    confirmTwoFactorForm: confirmTwoFactor.form,
    regenerateRecoveryCodesForm: regenerateTwoFactorRecoveryCodes.form,
} as const;

export function getPasskeyConfirmationRoutes(): {
    options: UrlMethodPair;
    submit: UrlMethodPair;
} {
    return {
        options: confirmPasskeyOptions(),
        submit: confirmPasskeyStore(),
    };
}

export function deletePasskeyById(id: number, onError: () => void): void {
    router.delete(destroyPasskeyAction.url(id), {
        preserveScroll: true,
        onError,
    });
}

export async function fetchTwoFactorQrCode(
    submit: HttpSubmitFn,
): Promise<TwoFactorSetupData> {
    return (await submit(twoFactorQrCode())) as TwoFactorSetupData;
}

export async function fetchTwoFactorSetupKey(
    submit: HttpSubmitFn,
): Promise<TwoFactorSecretKey> {
    return (await submit(twoFactorSecretKey())) as TwoFactorSecretKey;
}

export async function fetchTwoFactorRecoveryCodes(
    submit: HttpSubmitFn,
): Promise<string[]> {
    return (await submit(twoFactorRecoveryCodes())) as string[];
}
