import { Head } from '@inertiajs/react';
import { userProfileApi } from '../api/profile-api';
import AppearanceTabs from '@/shared/components/layout/appearance-tabs';
import Heading from '@/shared/components/layout/heading';

export default function Appearance() {
    return (
        <>
            <Head title="Appearance settings" />

            <h1 className="sr-only">Appearance settings</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Appearance settings"
                    description="Update the appearance settings for your account"
                />
                <AppearanceTabs />
            </div>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'Appearance settings',
            href: userProfileApi.appearanceSettings(),
        },
    ],
};
