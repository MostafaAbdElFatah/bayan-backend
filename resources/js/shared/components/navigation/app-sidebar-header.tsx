import { Link, usePage } from '@inertiajs/react';
import { LogIn } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { login } from '@/routes';
import { Breadcrumbs } from '@/shared/components/navigation/breadcrumbs';
import { LanguageSwitcher } from '@/shared/components/navigation/language-switcher';
import { Button } from '@/shared/components/ui/button/button';
import { SidebarTrigger } from '@/shared/components/ui/sidebar/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/shared/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { auth } = usePage().props;
    const { t } = useTranslation('common');

    return (
        <header className="app-sidebar-header justify-between">
            <div className="flex min-w-0 items-center gap-2">
                <SidebarTrigger className="-ms-1 shrink-0" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <div className="flex shrink-0 items-center gap-2">
                <LanguageSwitcher />
                {!auth?.user && (
                    <Button
                        variant="default"
                        size="sm"
                        className="h-8 gap-1.5 px-3 text-xs font-medium"
                        asChild
                    >
                        <Link
                            href={login()}
                            prefetch
                            data-test="header-login-link"
                        >
                            <LogIn className="size-3.5" aria-hidden="true" />
                            <span>{t('auth.logIn')}</span>
                        </Link>
                    </Button>
                )}
            </div>
        </header>
    );
}
