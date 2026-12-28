import type { ReactNode } from 'react';
import AppLayoutTemplate from '@/shared/layouts/app/app-sidebar-layout';
import type { BreadcrumbItem } from '@/shared/types';

export default function AppLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: ReactNode;
}) {
    return (
        <AppLayoutTemplate breadcrumbs={breadcrumbs}>
            {children}
        </AppLayoutTemplate>
    );
}
