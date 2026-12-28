import { router } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import Heading from '@/components/heading';
import { deletePasskeyById } from '@/features/auth/api/auth-api';
import PasskeyItem from '@/features/auth/components/passkey-item';
import PasskeyRegistration from '@/features/auth/components/passkey-register';
import type { ManagePasskeysProps } from '@/features/auth/types/auth.types';

export type Props = ManagePasskeysProps;

function EmptyState() {
    return (
        <div className="passkey-empty-state">
            <div className="passkey-empty-state__icon">
                <KeyRound className="size-7" />
            </div>
            <p className="font-medium">No passkeys yet</p>
            <p className="mt-1 text-sm text-muted-foreground">
                Add a passkey to sign in without a password
            </p>
        </div>
    );
}

export default function ManagePasskeys(props: Props) {
    const passkeys = props.passkeys ?? [];

    const handleDelete = (id: number, onError: () => void) => {
        deletePasskeyById(id, onError);
    };

    const handleRegisterSuccess = () => {
        router.reload();
    };

    if (!(props.canManagePasskeys ?? false)) {
        return null;
    }

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title="Passkeys"
                description="Manage your passkeys for passwordless sign-in"
            />

            <div className="passkey-list">
                {passkeys.length > 0 ? (
                    passkeys.map((passkey) => (
                        <PasskeyItem
                            key={passkey.id}
                            passkey={passkey}
                            onDelete={handleDelete}
                        />
                    ))
                ) : (
                    <EmptyState />
                )}
            </div>

            <PasskeyRegistration onSuccess={handleRegisterSuccess} />
        </div>
    );
}
