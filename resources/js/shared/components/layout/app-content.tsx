import type { ComponentProps } from 'react';
import { SidebarInset } from '@/shared/components/ui/sidebar/sidebar';
import { cn } from '@/shared/lib/utils';
import type { AppVariant } from '@/shared/types';

type Props = ComponentProps<'main'> & {
    variant?: AppVariant;
};

export function AppContent({
    variant = 'sidebar',
    className,
    children,
    ...props
}: Props) {
    if (variant === 'sidebar') {
        return (
            <SidebarInset className={className} {...props}>
                {children}
            </SidebarInset>
        );
    }

    return (
        <main className={cn('app-main-content', className)} {...props}>
            {children}
        </main>
    );
}
