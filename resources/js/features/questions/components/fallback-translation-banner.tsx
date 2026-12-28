import { Languages } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import {
    Alert,
    AlertDescription,
    AlertTitle,
} from '@/shared/components/ui/alert/alert';
import { Badge } from '@/shared/components/ui/badge/badge';
import {
    DEFAULT_LOCALE,
    FALLBACK_LOCALE,
    getLocaleDirection,
    resolveLocaleDisplayName,
} from '@/shared/lib/localization';
import type { FallbackTranslationBannerProps } from '../types/question.types';

export function FallbackTranslationBanner({
    fallbackNotice,
    availableLanguages = [],
    localeCode,
}: FallbackTranslationBannerProps) {
    const requestedCode =
        fallbackNotice.requestedCode ?? localeCode ?? FALLBACK_LOCALE;
    const displayedCode = fallbackNotice.displayedCode ?? DEFAULT_LOCALE;
    const { t } = useTranslation(['questions', 'common'], {
        lng: localeCode,
    });

    if (!fallbackNotice.applied) {
        return null;
    }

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
                <span>{t('questions:fallback.title')}</span>
                <Badge
                    variant="outline"
                    className="border-amber-500/40 font-mono text-[11px] uppercase"
                >
                    {requestedCode} → {displayedCode}
                </Badge>
            </AlertTitle>
            <AlertDescription className="text-foreground/85">
                <p>
                    {t('questions:fallback.body', {
                        requested: requestedCode,
                        displayed: displayedCode,
                    })}
                </p>
                {availableLanguages.length > 0 && (
                    <div className="mt-1 flex flex-wrap items-center gap-1.5 text-xs">
                        <span className="font-medium">
                            {t('common:attribution.availableLanguages')}
                        </span>
                        {availableLanguages.map((code) => (
                            <Badge
                                key={code}
                                variant="secondary"
                                className="text-[11px] font-medium"
                                lang={code}
                                dir={getLocaleDirection(code)}
                            >
                                {resolveLocaleDisplayName(code)}
                            </Badge>
                        ))}
                    </div>
                )}
            </AlertDescription>
        </Alert>
    );
}
