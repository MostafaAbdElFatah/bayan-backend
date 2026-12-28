import { Link } from '@inertiajs/react';
import { House } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { LanguageSwitcher } from '@/shared/components/navigation/language-switcher';
import { Button } from '@/shared/components/ui/button/button';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/shared/components/ui/tooltip/tooltip';
import { cn } from '@/shared/lib/utils';
import { authRoutes } from '../api/auth-api';

export function AuthNavHeader({ className }: { className?: string }) {
    const { t } = useTranslation('common');
    const homeLabel = t('navigation.home');

    return (
        <header
            className={cn('auth-nav-header', className)}
            data-test="auth-nav-header"
        >
            <nav
                className="auth-nav-header__inner"
                aria-label={t('navigation.menuTitle')}
            >
                <TooltipProvider delayDuration={0}>
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <Button
                                variant="outline"
                                size="icon"
                                className="size-8"
                                asChild
                            >
                                <Link
                                    href={authRoutes.home()}
                                    prefetch
                                    aria-label={homeLabel}
                                    data-test="auth-home-link"
                                >
                                    <House
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>
                            <p>{homeLabel}</p>
                        </TooltipContent>
                    </Tooltip>
                </TooltipProvider>

                <LanguageSwitcher />
            </nav>
        </header>
    );
}
