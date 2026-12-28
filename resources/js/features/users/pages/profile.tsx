import { Form, Head, usePage } from '@inertiajs/react';
import Heading from '@/shared/components/layout/heading';
import InputError from '@/shared/components/feedback/input-error';
import StatusBanner from '@/shared/components/feedback/status-banner';
import TextLink from '@/shared/components/navigation/text-link';
import { Button } from '@/shared/components/ui/button/button';
import { Input } from '@/shared/components/ui/input/input';
import { Label } from '@/shared/components/ui/label/label';
import { userProfileApi } from '../api/profile-api';
import DeleteUser from '../components/delete-user';
import type { ProfilePageProps } from '../types/user.types';

export default function Profile({ mustVerifyEmail, status }: ProfilePageProps) {
    const { auth } = usePage().props;
    const currentUser = auth.user;

    return (
        <>
            <Head title="Profile settings" />

            <h1 className="sr-only">Profile settings</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Profile"
                    description="Update your name and email address"
                />

                <Form
                    {...userProfileApi.updateProfileForm()}
                    options={{
                        preserveScroll: true,
                    }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Name</Label>

                                <Input
                                    id="name"
                                    className="mt-1 block w-full"
                                    defaultValue={currentUser?.name ?? ''}
                                    name="name"
                                    required
                                    autoComplete="name"
                                    placeholder="Full name"
                                />

                                <InputError
                                    className="mt-2"
                                    message={errors.name}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>

                                <Input
                                    id="email"
                                    type="email"
                                    className="mt-1 block w-full"
                                    defaultValue={currentUser?.email ?? ''}
                                    name="email"
                                    required
                                    autoComplete="username"
                                    placeholder="Email address"
                                />

                                <InputError
                                    className="mt-2"
                                    message={errors.email}
                                />
                            </div>

                            {mustVerifyEmail &&
                                currentUser?.email_verified_at === null && (
                                    <div>
                                        <p className="-mt-4 text-sm text-muted-foreground">
                                            Your email address is unverified.{' '}
                                            <TextLink
                                                href={userProfileApi.resendVerificationEmail()}
                                                as="button"
                                            >
                                                Click here to re-send the
                                                verification email.
                                            </TextLink>
                                        </p>

                                        {status ===
                                            'verification-link-sent' && (
                                            <StatusBanner
                                                variant="success"
                                                className="mt-2"
                                            >
                                                A new verification link has been
                                                sent to your email address.
                                            </StatusBanner>
                                        )}
                                    </div>
                                )}

                            <div className="flex items-center gap-4">
                                <Button
                                    disabled={processing}
                                    data-test="update-profile-button"
                                >
                                    Save
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>

            <DeleteUser />
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Profile settings',
            href: userProfileApi.profileSettings(),
        },
    ],
};
