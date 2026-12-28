import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { useTranslation } from 'react-i18next';
import Heading from '@/shared/components/layout/heading';
import { Button } from '@/shared/components/ui/button/button';
import { Separator } from '@/shared/components/ui/separator/separator';
import { SETTINGS_NAV_ITEMS } from '@/shared/constants/navigation';
import { useCurrentUrl } from '@/shared/hooks/use-current-url';
import { cn } from '@/shared/lib/utils';
import { toUrl } from '@/shared/utils/url';

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { t } = useTranslation('common');
    const settingsTitle = t('settings.title');

    return (
        <div className="app-settings-layout">
            <Heading
                title={settingsTitle}
                description={t('settings.description')}
            />

            <div className="app-settings-layout__grid">
                <aside className="app-settings-layout__aside">
                    <nav
                        className="app-settings-layout__nav"
                        aria-label={settingsTitle}
                    >
                        {SETTINGS_NAV_ITEMS.map((item, index) => {
                            const label = item.titleKey
                                ? t(item.titleKey)
                                : item.title;

                            return (
                                <Button
                                    key={`${toUrl(item.href)}-${index}`}
                                    size="sm"
                                    variant="ghost"
                                    asChild
                                    className={cn('w-full justify-start', {
                                        'bg-muted': isCurrentOrParentUrl(
                                            item.href,
                                        ),
                                    })}
                                >
                                    <Link href={item.href}>
                                        {item.icon && (
                                            <item.icon className="size-4" />
                                        )}
                                        {label}
                                    </Link>
                                </Button>
                            );
                        })}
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
