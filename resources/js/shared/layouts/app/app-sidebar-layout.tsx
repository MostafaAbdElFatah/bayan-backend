import { AppContent } from '@/shared/components/layout/app-content';
import { AppShell } from '@/shared/components/layout/app-shell';
import { AppSidebar } from '@/shared/components/navigation/app-sidebar';
import { AppSidebarHeader } from '@/shared/components/navigation/app-sidebar-header';
import type { AppLayoutProps } from '@/shared/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent variant="sidebar" className="min-w-0 overflow-x-clip">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                {children}
            </AppContent>
        </AppShell>
    );
}
