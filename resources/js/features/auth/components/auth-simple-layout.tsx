import { Link } from '@inertiajs/react';
import AppLogoIcon from '@/shared/components/branding/app-logo-icon';
import { authRoutes } from '../api/auth-api';
import type { AuthLayoutProps } from '../types/auth.types';
import { AuthNavHeader } from './auth-nav-header';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="auth-shell-simple">
            <AuthNavHeader />
            <div className="flex w-full flex-1 items-center justify-center">
                <div className="w-full max-w-sm">
                    <div className="flex flex-col gap-8">
                        <div className="flex flex-col items-center gap-4">
                            <Link
                                href={authRoutes.home()}
                                className="flex flex-col items-center gap-2 font-medium"
                            >
                                <div className="mb-1 flex size-9 items-center justify-center rounded-md">
                                    <AppLogoIcon className="auth-brand-mark size-9" />
                                </div>
                                <span className="sr-only">{title}</span>
                            </Link>

                            <div className="space-y-2 text-center">
                                <h1 className="text-xl font-medium">{title}</h1>
                                <p className="text-center text-sm text-muted-foreground">
                                    {description}
                                </p>
                            </div>
                        </div>
                        {children}
                    </div>
                </div>
            </div>
        </div>
    );
}
