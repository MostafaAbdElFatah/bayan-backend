import type { PropsWithChildren } from 'react';
import { LocalizationProvider } from '@/app/providers/localization-provider';
import { ThemeProvider } from '@/app/providers/theme-provider';
import { Toaster } from '@/shared/components/ui/sonner/sonner';
import { TooltipProvider } from '@/shared/components/ui/tooltip/tooltip';
import type { SharedLocale } from '@/shared/types';

export type AppProvidersProps = PropsWithChildren<{
    readonly initialLocale?: SharedLocale;
}>;

export function AppProviders({ initialLocale, children }: AppProvidersProps) {
    return (
        <LocalizationProvider initialLocale={initialLocale}>
            <ThemeProvider>
                <TooltipProvider delayDuration={0}>
                    {children}
                    <Toaster />
                </TooltipProvider>
            </ThemeProvider>
        </LocalizationProvider>
    );
}
