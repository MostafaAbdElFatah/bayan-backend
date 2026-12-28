import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Heading from '@/shared/components/layout/heading';
import { Button } from '@/shared/components/ui/button/button';
import { Separator } from '@/shared/components/ui/separator/separator';
import { useCurrentUrl } from '@/shared/hooks/use-current-url';
import { SETTINGS_NAV_ITEMS } from '@/shared/constants/navigation';
import { cn } from '@/shared/lib/utils';
import { toUrl } from '@/shared/utils/url';

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <div className="app-settings-layout">
            <Heading
                title="Settings"
                description="Manage your profile and account settings"
            />

            <div className="app-settings-layout__grid">
                <aside className="app-settings-layout__aside">
                    <nav
                        className="app-settings-layout__nav"
                        aria-label="Settings"
                    >
                        {SETTINGS_NAV_ITEMS.map((item, index) => (
                            <Button
                                key={`${toUrl(item.href)}-${index}`}
                                size="sm"
                                variant="ghost"
                                asChild
                                className={cn('w-full justify-start', {
                                    'bg-muted': isCurrentOrParentUrl(item.href),
                                })}
                            >
                                <Link href={item.href}>
                                    {item.icon && (
                                        <item.icon className="size-4" />
                                    )}
                                    {item.title}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                </aside>

                <Separator className="my-6 lg:hidden" />

                <div className="app-settings-layout__content">
                    <section className="app-settings-layout__sections">
                        {children}
                    </section>
                </div>
            </div>
        </div>
    );
}
