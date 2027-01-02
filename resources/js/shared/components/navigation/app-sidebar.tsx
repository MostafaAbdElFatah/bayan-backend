import { Link, usePage } from '@inertiajs/react';
import { dashboard, home } from '@/routes';
import AppLogo from '@/shared/components/branding/app-logo';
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
import { resolveMainNavItems } from '@/shared/constants/navigation';
import { DEFAULT_LOCALE, isRtlLocale } from '@/shared/lib/localization';

export function AppSidebar() {
    const { auth, locale } = usePage().props;
    const navItems = resolveMainNavItems(auth.user);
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
                <NavMain items={navItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
