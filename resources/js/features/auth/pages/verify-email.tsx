import { Form, Head } from '@inertiajs/react';
import StatusBanner from '@/shared/components/status-banner';
import TextLink from '@/shared/components/text-link';
import { Button } from '@/shared/components/ui/button';
import { Spinner } from '@/shared/components/ui/spinner';
import { authRoutes } from '../api/auth-api';

export default function VerifyEmail({ status }: { status?: string }) {
    return (
        <>
            <Head title="Email verification" />

            {status === 'verification-link-sent' && (
                <StatusBanner variant="success" centered className="mb-4">
                    A new verification link has been sent to the email address
                    you provided during registration.
                </StatusBanner>
            )}

            <Form
                {...authRoutes.resendVerificationForm()}
                className="space-y-6 text-center"
            >
                {({ processing }) => (
                    <>
                        <Button disabled={processing} variant="secondary">
                            {processing && <Spinner />}
                            Resend verification email
                        </Button>

                        <TextLink
                            href={authRoutes.logout()}
                            className="mx-auto block text-sm"
                        >
                            Log out
                        </TextLink>
                    </>
                )}
            </Form>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Email verification',
    description:
        'Please verify your email address by clicking on the link we just emailed to you.',
};
