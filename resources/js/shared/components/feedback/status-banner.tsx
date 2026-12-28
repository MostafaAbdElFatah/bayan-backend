import type { HTMLAttributes } from 'react';
import { cn } from '@/shared/lib/utils';

type StatusVariant = 'success' | 'danger' | 'warning' | 'info';

type Props = HTMLAttributes<HTMLDivElement> & {
    variant?: StatusVariant;
    centered?: boolean;
};

export default function StatusBanner({
    variant = 'success',
    centered = false,
    className,
    children,
    ...props
}: Props) {
    return (
        <div
            role="status"
            className={cn(
                'status-banner',
                `status-banner--${variant}`,
                centered && 'status-banner--centered',
                className,
            )}
            {...props}
        >
            {children}
        </div>
    );
}
