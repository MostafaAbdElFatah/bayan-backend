import type { LucideIcon } from 'lucide-react';
import { Monitor, Moon, Sun } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import type { Appearance } from '@/shared/hooks/use-appearance';
import { useAppearance } from '@/shared/hooks/use-appearance';
import { cn } from '@/shared/lib/utils';

export default function AppearanceToggleTab({
    className = '',
    ...props
}: HTMLAttributes<HTMLDivElement>) {
    const { appearance, updateAppearance } = useAppearance();

    const tabs: { value: Appearance; icon: LucideIcon; label: string }[] = [
        { value: 'light', icon: Sun, label: 'Light' },
        { value: 'dark', icon: Moon, label: 'Dark' },
        { value: 'system', icon: Monitor, label: 'System' },
    ];

    return (
        <div
            role="tablist"
            aria-label="Appearance mode"
            className={cn('segmented-tabs', className)}
            {...props}
        >
            {tabs.map(({ value, icon: Icon, label }) => {
                const isActive = appearance === value;

                return (
                    <button
                        key={value}
                        type="button"
                        role="tab"
                        aria-selected={isActive}
                        data-active={isActive}
                        onClick={() => updateAppearance(value)}
                        className="segmented-tabs__trigger"
                    >
                        <Icon className="-ml-1 size-4" />
                        <span>{label}</span>
                    </button>
                );
            })}
        </div>
    );
}
