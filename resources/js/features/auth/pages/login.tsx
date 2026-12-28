import { Form, Head, setLayoutProps } from '@inertiajs/react';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/shared/components/feedback/input-error';
import StatusBanner from '@/shared/components/feedback/status-banner';
import TextLink from '@/shared/components/navigation/text-link';
import { Button } from '@/shared/components/ui/button/button';
import { Checkbox } from '@/shared/components/ui/checkbox/checkbox';
import { Input } from '@/shared/components/ui/input/input';
import PasswordInput from '@/shared/components/ui/input/password-input';
import { Label } from '@/shared/components/ui/label/label';
import { Spinner } from '@/shared/components/ui/spinner/spinner';
import { authRoutes } from '../api/auth-api';
import PasskeyVerify from '../components/passkey-verify';
import type { LoginPageProps } from '../types/auth.types';

export default function Login({ status, canResetPassword }: LoginPageProps) {
    const { t } = useTranslation('auth');
    const title = t('login.title');
    const description = t('login.description');

    useEffect(() => {
        setLayoutProps({
            title,
            description,
        });
    }, [title, description]);

    return (
        <>
            <Head title={t('login.headTitle')} />

            <PasskeyVerify />

            <Form
                {...authRoutes.loginForm()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    {t('fields.email')}
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    required
                                    autoFocus
                                    tabIndex={1}
                                    autoComplete="email"
                                    placeholder={t('fields.emailPlaceholder')}
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <div className="flex items-center justify-between gap-2">
                                    <Label htmlFor="password">
                                        {t('fields.password')}
                                    </Label>
                                    {canResetPassword && (
                                        <TextLink
                                            href={authRoutes.forgotPasswordLink()}
                                            className="ms-auto text-sm"
                                            tabIndex={5}
                                        >
                                            {t('login.forgotPassword')}
                                        </TextLink>
                                    )}
                                </div>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    tabIndex={2}
                                    autoComplete="current-password"
                                    placeholder={t(
                                        'fields.passwordPlaceholder',
                                    )}
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="flex items-center gap-3">
                                <Checkbox
                                    id="remember"
                                    name="remember"
                                    tabIndex={3}
                                />
                                <Label htmlFor="remember">
                                    {t('fields.rememberMe')}
                                </Label>
                            </div>

                            <Button
                                type="submit"
                                className="mt-4 w-full"
                                tabIndex={4}
                                disabled={processing}
                                data-test="login-button"
                            >
                                {processing && <Spinner />}
                                {t('login.submit')}
                            </Button>
                        </div>

                        <div className="flex items-center justify-center gap-1.5 text-center text-sm text-muted-foreground">
                            <span>{t('login.noAccount')}</span>
                            <TextLink href={authRoutes.register()} tabIndex={5}>
                                {t('login.signUp')}
                            </TextLink>
                        </div>
                    </>
                )}
            </Form>

            {status && (
                <StatusBanner variant="success" centered className="mb-4">
                    {status}
                </StatusBanner>
            )}
        </>
    );
}
