import { Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/shared/components/ui/sidebar/sidebar';
import { useCurrentUrl } from '@/shared/hooks/use-current-url';
import type { NavItem } from '@/shared/types';

export function NavMain({ items }: { items: NavItem[] }) {
    const { isCurrentUrl } = useCurrentUrl();
    const { t } = useTranslation('common');

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>{t('navigation.platform')}</SidebarGroupLabel>
            <SidebarMenu>
                {items.map((item) => {
                    const label = item.titleKey ? t(item.titleKey) : item.title;

                    return (
                        <SidebarMenuItem key={item.titleKey ?? item.title}>
                            <SidebarMenuButton
                                asChild
                                isActive={isCurrentUrl(item.href)}
                                tooltip={{ children: label }}
                            >
                                <Link href={item.href} prefetch>
                                    {item.icon && <item.icon />}
                                    <span>{label}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}
