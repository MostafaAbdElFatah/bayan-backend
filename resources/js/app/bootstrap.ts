import { initializeTheme } from '@/shared/hooks/use-appearance';
import { registerLocalizedHttpInterceptor } from '@/shared/lib/localization';

export function bootstrapApplication(): void {
    initializeTheme();
    registerLocalizedHttpInterceptor();
}
