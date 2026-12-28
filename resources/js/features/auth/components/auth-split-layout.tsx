import { Link, usePage } from '@inertiajs/react';
import AppLogoIcon from '@/shared/components/branding/app-logo-icon';
import { authRoutes } from '../api/auth-api';
import type { AuthLayoutProps } from '../types/auth.types';
import { AuthNavHeader } from './auth-nav-header';

export default function AuthSplitLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    const { name } = usePage().props;

    return (
        <div className="auth-shell-split">
            <div className="auth-shell-split__hero">
                <Link
                    href={authRoutes.home()}
                    className="relative z-20 flex items-center text-lg font-medium"
                >
                    <AppLogoIcon className="auth-brand-mark auth-brand-mark--inverse me-2 size-8" />
                    {name}
                </Link>
            </div>
            <div className="flex min-h-dvh w-full flex-col p-6 lg:p-8">
                <AuthNavHeader />
                <div className="mx-auto flex w-full flex-1 flex-col justify-center gap-6 py-6 sm:w-[350px]">
                    <Link
                        href={authRoutes.home()}
                        className="relative z-20 flex items-center justify-center lg:hidden"
                    >
                        <AppLogoIcon className="auth-brand-mark h-10 sm:h-12" />
                    </Link>
                    <div className="flex flex-col items-start gap-2 text-start sm:items-center sm:text-center">
                        <h1 className="text-xl font-medium">{title}</h1>
                        <p className="text-sm text-balance text-muted-foreground">
                            {description}
                        </p>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
