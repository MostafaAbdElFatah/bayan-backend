import { AppContent } from '@/shared/components/layout/app-content';
import { AppHeader } from '@/shared/components/navigation/app-header';
import { AppShell } from '@/shared/components/layout/app-shell';
import type { AppLayoutProps } from '@/shared/types';

export default function AppHeaderLayout({
    children,
    breadcrumbs,
}: AppLayoutProps) {
    return (
        <AppShell variant="header">
            <AppHeader breadcrumbs={breadcrumbs} />
            <AppContent variant="header">{children}</AppContent>
        </AppShell>
    );
}
