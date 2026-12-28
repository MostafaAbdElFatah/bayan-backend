import { Form, Head, setLayoutProps } from '@inertiajs/react';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/shared/components/feedback/input-error';
import StatusBanner from '@/shared/components/feedback/status-banner';
import TextLink from '@/shared/components/navigation/text-link';
import { Button } from '@/shared/components/ui/button/button';
import { Input } from '@/shared/components/ui/input/input';
import { Label } from '@/shared/components/ui/label/label';
import { Spinner } from '@/shared/components/ui/spinner/spinner';
import { authRoutes } from '../api/auth-api';

export default function ForgotPassword({ status }: { status?: string }) {
    const { t } = useTranslation('auth');
    const title = t('forgotPassword.title');
    const description = t('forgotPassword.description');

    useEffect(() => {
        setLayoutProps({
            title,
            description,
        });
    }, [title, description]);

    return (
        <>
            <Head title={t('forgotPassword.headTitle')} />

            {status && (
                <StatusBanner variant="success" centered className="mb-4">
                    {status}
                </StatusBanner>
            )}

            <div className="space-y-6">
                <Form {...authRoutes.forgotPasswordForm()}>
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    {t('fields.email')}
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    autoComplete="off"
                                    autoFocus
                                    placeholder={t('fields.emailPlaceholder')}
                                />

                                <InputError message={errors.email} />
                            </div>

                            <div className="my-6 flex items-center justify-start">
                                <Button
                                    className="w-full"
                                    disabled={processing}
                                    data-test="email-password-reset-link-button"
                                >
                                    {processing && <Spinner />}
                                    {t('forgotPassword.submit')}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>

                <div className="flex items-center justify-center gap-1.5 text-center text-sm text-muted-foreground">
                    <span>{t('forgotPassword.orReturnTo')}</span>
                    <TextLink href={authRoutes.login()}>
                        {t('forgotPassword.logIn')}
                    </TextLink>
                </div>
            </div>
        </>
    );
}
