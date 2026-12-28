import type { HTMLAttributes } from 'react';
import { cn } from '@/shared/lib/utils';

export default function InputError({
    message,
    className = '',
    ...props
}: HTMLAttributes<HTMLParagraphElement> & { message?: string }) {
    return message ? (
        <p
            {...props}
            className={cn('status-banner status-banner--danger', className)}
        >
            {message}
        </p>
    ) : null;
}
