import { Breadcrumbs } from '@/shared/components/breadcrumbs';
import { SidebarTrigger } from '@/shared/components/ui/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/shared/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    return (
        <header className="app-sidebar-header">
            <div className="flex items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
        </header>
    );
}
