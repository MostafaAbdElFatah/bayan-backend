import { useTranslation } from 'react-i18next';
import { Badge } from '@/shared/components/ui/badge/badge';
import {
    type MethodologyTranslationKey,
    resolveMethodologyTranslationKey,
} from '@/shared/lib/localization';
import { cn } from '@/shared/lib/utils';
import type { MethodologyStepsTimelineProps } from '../types/question.types';

const METHODOLOGY_TONE_CLASSES: Readonly<
    Record<MethodologyTranslationKey, string>
> = {
    descriptive:
        'border-sky-500/30 bg-sky-500/10 text-sky-800 dark:text-sky-200',
    experimental:
        'border-emerald-500/30 bg-emerald-500/10 text-emerald-800 dark:text-emerald-200',
    analytical:
        'border-indigo-500/30 bg-indigo-500/10 text-indigo-800 dark:text-indigo-200',
    comparative:
        'border-amber-500/30 bg-amber-500/10 text-amber-800 dark:text-amber-200',
    historical:
        'border-orange-500/30 bg-orange-500/10 text-orange-800 dark:text-orange-200',
    inductive:
        'border-teal-500/30 bg-teal-500/10 text-teal-800 dark:text-teal-200',
    deductive:
        'border-violet-500/30 bg-violet-500/10 text-violet-800 dark:text-violet-200',
};

export function MethodologyStepsTimeline({
    steps,
    localeCode,
}: MethodologyStepsTimelineProps) {
    const { t } = useTranslation('methodology', {
        lng: localeCode,
    });

    if (steps.length === 0) {
        return null;
    }

    const orderedSteps = [...steps].sort(
        (first, second) => first.step_order - second.step_order,
    );
    const headingText = t('heading');

    return (
        <section
            className="flex flex-col gap-4 pt-2"
            aria-label={headingText}
            data-test="methodology-steps-timeline"
        >
            <h4 className="text-sm font-semibold text-foreground">
                {headingText}
            </h4>

            <ol className="relative ms-3 flex flex-col gap-4 border-s border-border ps-6">
                {orderedSteps.map((step) => {
                    const methodologyKey = resolveMethodologyTranslationKey(
                        step.methodology_type.key,
                    );
                    const badgeLabel =
                        methodologyKey !== null
                            ? t(methodologyKey)
                            : step.methodology_type.key;
                    const toneClass =
                        methodologyKey !== null
                            ? METHODOLOGY_TONE_CLASSES[methodologyKey]
                            : 'border-border bg-muted text-foreground';

                    return (
                        <li
                            key={step.id}
                            className="relative flex flex-col gap-1.5"
                            data-test={`methodology-step-${step.step_order}`}
                        >
                            <span
                                className="absolute -start-[31px] top-0.5 flex size-5 items-center justify-center rounded-full border border-border bg-background font-mono text-[11px] font-semibold text-foreground"
                                aria-hidden="true"
                            >
                                {step.step_order}
                            </span>

                            <div className="flex flex-wrap items-center gap-2">
                                <span className="text-xs font-medium text-muted-foreground">
                                    {t('stepLabel', {
                                        order: step.step_order,
                                    })}
                                </span>
                                <Badge
                                    variant="outline"
                                    className={cn('font-medium', toneClass)}
                                    data-methodology-type={
                                        methodologyKey ??
                                        step.methodology_type.key
                                    }
                                >
                                    <span>{badgeLabel}</span>
                                </Badge>
                            </div>

                            {step.name && (
                                <p className="text-sm font-semibold text-foreground">
                                    {step.name}
                                </p>
                            )}

                            {step.description && (
                                <p className="max-w-prose text-sm leading-relaxed text-muted-foreground">
                                    {step.description}
                                </p>
                            )}
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}
