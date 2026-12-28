import { usePage } from '@inertiajs/react';
import { useEffect, type ReactNode } from 'react';
import AppLayoutTemplate from '@/shared/layouts/app/app-sidebar-layout';
import type { BreadcrumbItem } from '@/shared/types';

export default function AppLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: ReactNode;
}) {
    const { locale } = usePage().props;
    const activeCode = locale?.active.code;
    const activeDirection = locale?.active.direction;

    useEffect(() => {
        if (
            typeof document === 'undefined' ||
            !activeCode ||
            !activeDirection
        ) {
            return;
        }

        document.documentElement.lang = activeCode;
        document.documentElement.dir = activeDirection;
    }, [activeCode, activeDirection]);

    return (
        <AppLayoutTemplate breadcrumbs={breadcrumbs}>
            {children}
        </AppLayoutTemplate>
    );
}
