import { Link, usePage } from '@inertiajs/react';
import { Menu, Search } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { dashboard, home, login } from '@/routes';
import AppLogo from '@/shared/components/branding/app-logo';
import AppLogoIcon from '@/shared/components/branding/app-logo-icon';
import { Breadcrumbs } from '@/shared/components/navigation/breadcrumbs';
import { LanguageSwitcher } from '@/shared/components/navigation/language-switcher';
import { UserMenuContent } from '@/shared/components/navigation/user-menu-content';
import {
    Avatar,
    AvatarFallback,
    AvatarImage,
} from '@/shared/components/ui/avatar/avatar';
import { Button } from '@/shared/components/ui/button/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/shared/components/ui/dropdown-menu/dropdown-menu';
import {
    NavigationMenu,
    NavigationMenuItem,
    NavigationMenuList,
    navigationMenuTriggerStyle,
} from '@/shared/components/ui/navigation-menu/navigation-menu';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/shared/components/ui/sheet/sheet';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/shared/components/ui/tooltip/tooltip';
import {
    HEADER_EXTERNAL_NAV_ITEMS,
    resolveMainNavItems,
} from '@/shared/constants/navigation';
import { useCurrentUrl } from '@/shared/hooks/use-current-url';
import { useInitials } from '@/shared/hooks/use-initials';
import { DEFAULT_LOCALE, isRtlLocale } from '@/shared/lib/localization';
import { cn } from '@/shared/lib/utils';
import type { BreadcrumbItem } from '@/shared/types';
import { toUrl } from '@/shared/utils/url';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

export function AppHeader({ breadcrumbs = [] }: Props) {
    const page = usePage();
    const { auth, locale } = page.props;
    const navItems = resolveMainNavItems(auth.user);
    const { t } = useTranslation('common');
    const getInitials = useInitials();
    const { isCurrentUrl, whenCurrentUrl } = useCurrentUrl();
    const sheetSide = isRtlLocale(
        locale?.active.code ?? DEFAULT_LOCALE,
        locale?.active.direction,
    )
        ? 'right'
        : 'left';
    const brandHref = auth.user ? dashboard() : home();

    return (
        <>
            <div className="app-header">
                <div className="app-header__inner">
                    {/* Mobile Menu */}
                    <div className="lg:hidden">
                        <Sheet>
                            <SheetTrigger asChild>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="me-2 h-8.5 w-8.5"
                                >
                                    <Menu className="size-5" />
                                </Button>
                            </SheetTrigger>
                            <SheetContent
                                side={sheetSide}
                                className="flex h-full w-64 flex-col items-stretch justify-between bg-sidebar"
                            >
                                <SheetTitle className="sr-only">
                                    {t('navigation.menuTitle')}
                                </SheetTitle>
                                <SheetHeader className="flex justify-start text-start">
                                    <AppLogoIcon className="auth-brand-mark size-6" />
                                </SheetHeader>
                                <div className="flex h-full flex-1 flex-col gap-4 p-4">
                                    <div className="flex h-full flex-col justify-between text-sm">
                                        <div className="flex flex-col gap-4">
                                            {navItems.map((item) => {
                                                const label = item.titleKey
                                                    ? t(item.titleKey)
                                                    : item.title;

                                                return (
                                                    <Link
                                                        key={
                                                            item.titleKey ??
                                                            item.title
                                                        }
                                                        href={item.href}
                                                        className="flex items-center gap-2 font-medium"
                                                    >
                                                        {item.icon && (
                                                            <item.icon className="size-5" />
                                                        )}
                                                        <span>{label}</span>
                                                    </Link>
                                                );
                                            })}
                                        </div>

                                        <div className="flex flex-col gap-4">
                                            {HEADER_EXTERNAL_NAV_ITEMS.map(
                                                (item) => {
                                                    const label = item.titleKey
                                                        ? t(item.titleKey)
                                                        : item.title;

                                                    return (
                                                        <a
                                                            key={
                                                                item.titleKey ??
                                                                item.title
                                                            }
                                                            href={toUrl(
                                                                item.href,
                                                            )}
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            className="flex items-center gap-2 font-medium"
                                                        >
                                                            {item.icon && (
                                                                <item.icon className="size-5" />
                                                            )}
                                                            <span>{label}</span>
                                                        </a>
                                                    );
                                                },
                                            )}
                                        </div>
                                    </div>
                                </div>
                            </SheetContent>
                        </Sheet>
                    </div>

                    <Link
                        href={brandHref}
                        prefetch
                        className="flex items-center gap-2"
                    >
                        <AppLogo />
                    </Link>

                    {/* Desktop Navigation */}
                    <div className="ms-6 hidden h-full items-center gap-6 lg:flex">
                        <NavigationMenu className="flex h-full items-stretch">
                            <NavigationMenuList className="flex h-full items-stretch gap-2">
                                {navItems.map((item, index) => {
                                    const label = item.titleKey
                                        ? t(item.titleKey)
                                        : item.title;

                                    return (
                                        <NavigationMenuItem
                                            key={index}
                                            className="relative flex h-full items-center"
                                        >
                                            <Link
                                                href={item.href}
                                                className={cn(
                                                    navigationMenuTriggerStyle(),
                                                    whenCurrentUrl(
                                                        item.href,
                                                        'nav-item--active',
                                                    ),
                                                    'h-9 cursor-pointer px-3',
                                                )}
                                            >
                                                {item.icon && (
                                                    <item.icon className="me-2 size-4" />
                                                )}
                                                {label}
                                            </Link>
                                            {isCurrentUrl(item.href) && (
                                                <div className="nav-active-indicator" />
                                            )}
                                        </NavigationMenuItem>
                                    );
                                })}
                            </NavigationMenuList>
                        </NavigationMenu>
                    </div>

                    <div className="ms-auto flex items-center gap-2">
                        <div className="relative flex items-center gap-1">
                            <Button
                                variant="ghost"
                                size="icon"
                                className="group size-9 cursor-pointer"
                            >
                                <Search className="size-5 opacity-80 group-hover:opacity-100" />
                            </Button>
                            <div className="ms-1 hidden gap-1 lg:flex">
                                {HEADER_EXTERNAL_NAV_ITEMS.map((item) => {
                                    const label = item.titleKey
                                        ? t(item.titleKey)
                                        : item.title;

                                    return (
                                        <Tooltip
                                            key={item.titleKey ?? item.title}
                                        >
                                            <TooltipTrigger>
                                                <a
                                                    href={toUrl(item.href)}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="header-icon-link"
                                                >
                                                    <span className="sr-only">
                                                        {label}
                                                    </span>
                                                    {item.icon && (
                                                        <item.icon className="header-icon-link__icon" />
                                                    )}
                                                </a>
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                <p>{label}</p>
                                            </TooltipContent>
                                        </Tooltip>
                                    );
                                })}
                            </div>
                        </div>

                        <LanguageSwitcher />

                        {auth.user ? (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        className="size-10 rounded-full p-1"
                                    >
                                        <Avatar className="size-8 overflow-hidden rounded-full">
                                            <AvatarImage
                                                src={auth.user.avatar}
                                                alt={auth.user.name}
                                            />
                                            <AvatarFallback className="avatar-initials">
                                                {getInitials(auth.user.name)}
                                            </AvatarFallback>
                                        </Avatar>
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    className="w-56"
                                    align="end"
                                >
                                    <UserMenuContent user={auth.user} />
                                </DropdownMenuContent>
                            </DropdownMenu>
                        ) : (
                            <Button variant="ghost" size="sm" asChild>
                                <Link href={login()}>{t('auth.logIn')}</Link>
                            </Button>
                        )}
                    </div>
                </div>
            </div>
            {breadcrumbs.length > 1 && (
                <div className="app-header__breadcrumbs">
                    <div className="app-header__breadcrumbs-inner">
                        <Breadcrumbs breadcrumbs={breadcrumbs} />
                    </div>
                </div>
            )}
        </>
    );
}
