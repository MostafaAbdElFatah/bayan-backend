import { Breadcrumbs } from '@/shared/components/navigation/breadcrumbs';
import { SidebarTrigger } from '@/shared/components/ui/sidebar/sidebar';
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
