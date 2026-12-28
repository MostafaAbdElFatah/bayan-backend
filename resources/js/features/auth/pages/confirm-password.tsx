import { Form, Head } from '@inertiajs/react';
import { authRoutes, getPasskeyConfirmationRoutes } from '../api/auth-api';
import PasskeyVerify from '../components/passkey-verify';
import InputError from '@/shared/components/feedback/input-error';
import { Button } from '@/shared/components/ui/button/button';
import { Label } from '@/shared/components/ui/label/label';
import PasswordInput from '@/shared/components/ui/input/password-input';
import { Spinner } from '@/shared/components/ui/spinner/spinner';

export default function ConfirmPassword() {
    return (
        <>
            <Head title="Confirm password" />

            <PasskeyVerify
                routes={getPasskeyConfirmationRoutes()}
                label="Confirm with passkey"
                loadingLabel="Confirming..."
                separator="Or confirm with password"
            />

            <Form
                {...authRoutes.confirmPasswordForm()}
                resetOnSuccess={['password']}
            >
                {({ processing, errors }) => (
                    <div className="space-y-6">
                        <div className="grid gap-2">
                            <Label htmlFor="password">Password</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                placeholder="Password"
                                autoComplete="current-password"
                                autoFocus
                            />

                            <InputError message={errors.password} />
                        </div>

                        <div className="flex items-center">
                            <Button
                                className="w-full"
                                disabled={processing}
                                data-test="confirm-password-button"
                            >
                                {processing && <Spinner />}
                                Confirm password
                            </Button>
                        </div>
                    </div>
                )}
            </Form>
        </>
    );
}

ConfirmPassword.layout = {
    title: 'Confirm password',
    description:
        'This is a secure area of the application. Please confirm your password before continuing.',
};
