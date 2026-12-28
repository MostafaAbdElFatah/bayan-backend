import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { SETTINGS_NAV_ITEMS } from '@/lib/navigation';
import { cn, toUrl } from '@/lib/utils';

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
