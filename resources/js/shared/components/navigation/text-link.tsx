import { Link } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { cn } from '@/shared/lib/utils';

type Props = ComponentProps<typeof Link>;

export default function TextLink({
    className = '',
    children,
    ...props
}: Props) {
    return (
        <Link className={cn('text-link', className)} {...props}>
            {children}
        </Link>
    );
}
