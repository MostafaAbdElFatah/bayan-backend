import { Link, usePage } from '@inertiajs/react';
import { Check, Languages } from 'lucide-react';
import { Button } from '@/shared/components/ui/button/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/shared/components/ui/dropdown-menu/dropdown-menu';

/**
 * Build a locale-switched URL preserving the current pathname and active filters
 * while resetting stale pagination page offsets.
 */
export function buildLanguageSwitchUrl(
    currentUrl: string,
    languageCode: string,
): string {
    const parsed = new URL(currentUrl, 'http://localhost');
    parsed.searchParams.set('lang', languageCode);
    parsed.searchParams.delete('page');

    return `${parsed.pathname}${parsed.search}${parsed.hash}`;
}

export function LanguageSwitcher() {
    const page = usePage();
    const locale = page.props.locale;

    if (!locale) {
        return null;
    }

    const { active, available } = locale;
    const switcherLabel =
        active.code === 'ar' ? 'تغيير لغة العرض' : 'Switch display language';

    if (available.length <= 1) {
        return (
            <span
                className="inline-flex h-8 items-center gap-1.5 rounded-md border border-border px-2.5 text-xs font-medium text-muted-foreground"
                lang={active.code}
                dir={active.direction}
            >
                <Languages className="size-3.5" aria-hidden="true" />
                <span>{active.name}</span>
            </span>
        );
    }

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
                    <span lang={active.code} dir={active.direction}>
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
                                className="flex w-full items-center justify-between gap-3"
                                data-test={`language-option-${language.code}`}
                            >
                                <span
                                    className="flex items-center gap-2"
                                    lang={language.code}
                                    dir={language.direction}
                                >
                                    <span className="font-medium">
                                        {language.name}
                                    </span>
                                    <span className="font-mono text-[10px] text-muted-foreground uppercase">
                                        {language.direction}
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
