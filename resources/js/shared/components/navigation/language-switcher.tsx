import { Link, usePage } from '@inertiajs/react';
import { Check, Languages } from 'lucide-react';
import type { MouseEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/shared/components/ui/button/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/shared/components/ui/dropdown-menu/dropdown-menu';
import {
    buildLanguageSwitchUrl,
    changeAppLanguage,
    getLocaleDirection,
} from '@/shared/lib/localization';
import type { SharedLanguage } from '@/shared/types';

export { buildLanguageSwitchUrl };

export function LanguageSwitcher() {
    const page = usePage();
    const { t } = useTranslation('common');
    const locale = page.props.locale;

    if (!locale) {
        return null;
    }

    const { active, available } = locale;
    const activeDirection = getLocaleDirection(active.code, active.direction);
    const switcherLabel = t('languageSwitcher.ariaLabel');

    if (available.length <= 1) {
        return (
            <span
                className="inline-flex h-8 items-center gap-1.5 rounded-md border border-border px-2.5 text-xs font-medium text-muted-foreground"
                lang={active.code}
                dir={activeDirection}
            >
                <Languages className="size-3.5" aria-hidden="true" />
                <span>{active.name}</span>
            </span>
        );
    }

    const handleLanguageSelect = (
        event: MouseEvent<Element>,
        language: SharedLanguage,
        href: string,
    ): void => {
        if (
            event.defaultPrevented ||
            event.button !== 0 ||
            event.metaKey ||
            event.ctrlKey ||
            event.shiftKey ||
            event.altKey
        ) {
            return;
        }

        event.preventDefault();

        void changeAppLanguage(language.code, {
            availableLanguages: available,
            direction: language.direction,
            visitUrl: href,
            preserveScroll: true,
        });
    };

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="outline"
                    size="sm"
                    className="h-8 gap-1.5 px-2.5 text-xs font-medium"
                    aria-label={switcherLabel}
                    data-test="language-switcher-trigger"
                >
                    <Languages
                        className="size-3.5 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <span lang={active.code} dir={activeDirection}>
                        {active.name}
                    </span>
                    <span className="rounded bg-muted px-1 py-0.5 font-mono text-[10px] text-muted-foreground uppercase">
                        {active.code}
                    </span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="min-w-44">
                {available.map((language) => {
                    const isActive = language.code === active.code;
                    const languageDirection = getLocaleDirection(
                        language.code,
                        language.direction,
                    );
                    const href = buildLanguageSwitchUrl(
                        page.url,
                        language.code,
                    );

                    return (
                        <DropdownMenuItem
                            key={language.code}
                            asChild
                            className="cursor-pointer"
                        >
                            <Link
                                href={href}
                                preserveScroll
                                onClick={(event) =>
                                    handleLanguageSelect(event, language, href)
                                }
                                className="flex w-full items-center justify-between gap-3"
                                data-test={`language-option-${language.code}`}
                            >
                                <span
                                    className="flex items-center gap-2"
                                    lang={language.code}
                                    dir={languageDirection}
                                >
                                    <span className="font-medium">
                                        {language.name}
                                    </span>
                                    <span className="font-mono text-[10px] text-muted-foreground uppercase">
                                        {languageDirection}
                                    </span>
                                </span>
                                {isActive && (
                                    <Check
                                        className="size-4 text-foreground"
                                        aria-hidden="true"
                                    />
                                )}
                            </Link>
                        </DropdownMenuItem>
                    );
                })}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
