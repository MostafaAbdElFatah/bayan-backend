import { cn } from '@/shared/lib/utils';

export default function Heading({
    title,
    description,
    variant = 'default',
}: {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
}) {
    return (
        <header
            className={cn(
                'section-heading',
                variant === 'small' && 'section-heading--small',
            )}
        >
            <h2 className="section-heading__title">{title}</h2>
            {description && (
                <p className="section-heading__description">{description}</p>
            )}
        </header>
    );
}
