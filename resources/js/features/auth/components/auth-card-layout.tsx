import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import AppLogoIcon from '@/shared/components/branding/app-logo-icon';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/shared/components/ui/card/card';
import { authRoutes } from '../api/auth-api';
import { AuthNavHeader } from './auth-nav-header';

export default function AuthCardLayout({
    children,
    title,
    description,
}: PropsWithChildren<{
    name?: string;
    title?: string;
    description?: string;
}>) {
    return (
        <div className="auth-shell-card">
            <AuthNavHeader />
            <div className="flex w-full flex-1 items-center justify-center">
                <div className="flex w-full max-w-md flex-col gap-6">
                    <Link
                        href={authRoutes.home()}
                        className="flex items-center gap-2 self-center font-medium"
                    >
                        <div className="flex size-9 items-center justify-center">
                            <AppLogoIcon className="auth-brand-mark size-9" />
                        </div>
                    </Link>

                    <div className="flex flex-col gap-6">
                        <Card className="rounded-xl">
                            <CardHeader className="px-10 pt-8 pb-0 text-center">
                                <CardTitle className="text-xl">
                                    {title}
                                </CardTitle>
                                <CardDescription>{description}</CardDescription>
                            </CardHeader>
                            <CardContent className="px-10 py-8">
                                {children}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </div>
    );
}
