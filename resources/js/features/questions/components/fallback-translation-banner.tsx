import { Languages } from 'lucide-react';
import {
    Alert,
    AlertDescription,
    AlertTitle,
} from '@/shared/components/ui/alert/alert';
import { Badge } from '@/shared/components/ui/badge/badge';
import type { FallbackTranslationBannerProps } from '../types/question.types';
import { getQuestionsCopy } from '../utils/questions-copy';

export function FallbackTranslationBanner({
    fallbackNotice,
    availableLanguages = [],
    localeCode,
}: FallbackTranslationBannerProps) {
    if (!fallbackNotice.applied) {
        return null;
    }

    const requestedCode = fallbackNotice.requestedCode ?? localeCode ?? 'en';
    const displayedCode = fallbackNotice.displayedCode ?? 'ar';
    const copy = getQuestionsCopy(localeCode ?? requestedCode);

    return (
        <Alert
            className="border-amber-500/35 bg-amber-500/8 text-foreground dark:border-amber-400/30 dark:bg-amber-400/10"
            data-test="fallback-translation-banner"
        >
            <Languages
                className="size-4 text-amber-700 dark:text-amber-300"
                aria-hidden="true"
            />
            <AlertTitle className="flex flex-wrap items-center gap-2 font-semibold text-foreground">
                <span>{copy.fallbackTitle}</span>
                <Badge
                    variant="outline"
                    className="border-amber-500/40 font-mono text-[11px] uppercase"
                >
                    {requestedCode} → {displayedCode}
                </Badge>
            </AlertTitle>
            <AlertDescription className="text-foreground/85">
                <p>{copy.fallbackBody(requestedCode, displayedCode)}</p>
                {availableLanguages.length > 0 && (
                    <div className="mt-1 flex flex-wrap items-center gap-1.5 text-xs">
                        <span className="font-medium">
                            {copy.availableInLabel}
                        </span>
                        {availableLanguages.map((code) => (
                            <Badge
                                key={code}
                                variant="secondary"
                                className="font-mono text-[10px] uppercase"
                            >
                                {code}
                            </Badge>
                        ))}
                    </div>
                )}
            </AlertDescription>
        </Alert>
    );
}
