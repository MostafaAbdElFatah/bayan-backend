import { Link, usePage } from '@inertiajs/react';
import { dashboard, home } from '@/routes';
import AppLogo from '@/shared/components/branding/app-logo';
import { NavFooter } from '@/shared/components/navigation/nav-footer';
import { NavMain } from '@/shared/components/navigation/nav-main';
import { NavUser } from '@/shared/components/navigation/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/shared/components/ui/sidebar/sidebar';
import {
    MAIN_NAV_ITEMS,
    SIDEBAR_FOOTER_NAV_ITEMS,
} from '@/shared/constants/navigation';
import { DEFAULT_LOCALE, isRtlLocale } from '@/shared/lib/localization';

export function AppSidebar() {
    const { auth, locale } = usePage().props;
    const sidebarSide = isRtlLocale(
        locale?.active.code ?? DEFAULT_LOCALE,
        locale?.active.direction,
    )
        ? 'right'
        : 'left';
    const brandHref = auth.user ? dashboard() : home();

    return (
        <Sidebar side={sidebarSide} collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={brandHref} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={MAIN_NAV_ITEMS} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter
                    items={SIDEBAR_FOOTER_NAV_ITEMS}
                    className="mt-auto"
                />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
