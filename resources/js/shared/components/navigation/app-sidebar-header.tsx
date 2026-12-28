import { Breadcrumbs } from '@/shared/components/navigation/breadcrumbs';
import { LanguageSwitcher } from '@/shared/components/navigation/language-switcher';
import { SidebarTrigger } from '@/shared/components/ui/sidebar/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/shared/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    return (
        <header className="app-sidebar-header justify-between">
            <div className="flex min-w-0 items-center gap-2">
                <SidebarTrigger className="-ms-1 shrink-0" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <div className="flex shrink-0 items-center gap-2">
                <LanguageSwitcher />
            </div>
        </header>
    );
}
