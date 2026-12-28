import type { PropsWithChildren } from 'react';
import { ThemeProvider } from '@/app/providers/theme-provider';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';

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
