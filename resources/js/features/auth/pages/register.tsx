import { Form, Head, setLayoutProps } from '@inertiajs/react';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/shared/components/feedback/input-error';
import TextLink from '@/shared/components/navigation/text-link';
import { Button } from '@/shared/components/ui/button/button';
import { Input } from '@/shared/components/ui/input/input';
import PasswordInput from '@/shared/components/ui/input/password-input';
import { Label } from '@/shared/components/ui/label/label';
import { Spinner } from '@/shared/components/ui/spinner/spinner';
import { authRoutes } from '../api/auth-api';
import type { RegisterPageProps } from '../types/auth.types';

export default function Register({ passwordRules }: RegisterPageProps) {
    const { t } = useTranslation('auth');
    const title = t('register.title');
    const description = t('register.description');

    useEffect(() => {
        setLayoutProps({
            title,
            description,
        });
    }, [title, description]);

    return (
        <>
            <Head title={t('register.headTitle')} />
            <Form
                {...authRoutes.registerForm()}
                resetOnSuccess={['password', 'password_confirmation']}
                disableWhileProcessing
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="name">{t('fields.name')}</Label>
                                <Input
                                    id="name"
                                    type="text"
                                    required
                                    autoFocus
                                    tabIndex={1}
                                    autoComplete="name"
                                    name="name"
                                    placeholder={t('fields.namePlaceholder')}
                                />
                                <InputError
                                    message={errors.name}
                                    className="mt-2"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    {t('fields.email')}
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    required
                                    tabIndex={2}
                                    autoComplete="email"
                                    name="email"
                                    placeholder={t('fields.emailPlaceholder')}
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">
                                    {t('fields.password')}
                                </Label>
                                <PasswordInput
                                    id="password"
                                    required
                                    tabIndex={3}
                                    autoComplete="new-password"
                                    name="password"
                                    placeholder={t(
                                        'fields.passwordPlaceholder',
                                    )}
                                    passwordrules={passwordRules}
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    {t('fields.confirmPassword')}
                                </Label>
                                <PasswordInput
                                    id="password_confirmation"
                                    required
                                    tabIndex={4}
                                    autoComplete="new-password"
                                    name="password_confirmation"
                                    placeholder={t(
                                        'fields.confirmPasswordPlaceholder',
                                    )}
                                    passwordrules={passwordRules}
                                />
                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>

                            <Button
                                type="submit"
                                className="mt-2 w-full"
                                tabIndex={5}
                                data-test="register-user-button"
                            >
                                {processing && <Spinner />}
                                {t('register.submit')}
                            </Button>
                        </div>

                        <div className="flex items-center justify-center gap-1.5 text-center text-sm text-muted-foreground">
                            <span>{t('register.hasAccount')}</span>
                            <TextLink href={authRoutes.login()} tabIndex={6}>
                                {t('register.logIn')}
                            </TextLink>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}
