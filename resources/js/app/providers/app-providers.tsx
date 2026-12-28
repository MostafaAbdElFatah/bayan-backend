import type { PropsWithChildren } from 'react';
import { ThemeProvider } from '@/app/providers/theme-provider';
import { Toaster } from '@/shared/components/ui/sonner/sonner';
import { TooltipProvider } from '@/shared/components/ui/tooltip/tooltip';

export function AppProviders({ children }: PropsWithChildren) {
    return (
        <ThemeProvider>
            <TooltipProvider delayDuration={0}>
                {children}
                <Toaster />
            </TooltipProvider>
        </ThemeProvider>
    );
}
