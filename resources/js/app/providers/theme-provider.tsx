import type { PropsWithChildren } from 'react';
import { createContext, useContext } from 'react';
import type { UseAppearanceReturn } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';

const ThemeContext = createContext<UseAppearanceReturn | null>(null);

export function ThemeProvider({ children }: PropsWithChildren) {
    const appearanceState = useAppearance();

    return (
        <ThemeContext.Provider value={appearanceState}>
            {children}
        </ThemeContext.Provider>
    );
}

export function useTheme(): UseAppearanceReturn {
    const context = useContext(ThemeContext);

    if (!context) {
        throw new Error('useTheme must be used within a ThemeProvider');
    }

    return context;
}
