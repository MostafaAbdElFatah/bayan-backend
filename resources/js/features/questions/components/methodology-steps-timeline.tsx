import { Badge } from '@/shared/components/ui/badge/badge';
import { cn } from '@/shared/lib/utils';
import type { MethodologyStepsTimelineProps } from '../types/question.types';
import {
    getMethodologyBadgeLabel,
    getQuestionsCopy,
} from '../utils/questions-copy';

const METHODOLOGY_TONE_CLASSES: Record<number, string> = {
    1: 'border-sky-500/30 bg-sky-500/10 text-sky-800 dark:text-sky-200',
    2: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-800 dark:text-emerald-200',
    3: 'border-indigo-500/30 bg-indigo-500/10 text-indigo-800 dark:text-indigo-200',
    4: 'border-amber-500/30 bg-amber-500/10 text-amber-800 dark:text-amber-200',
    5: 'border-orange-500/30 bg-orange-500/10 text-orange-800 dark:text-orange-200',
    6: 'border-teal-500/30 bg-teal-500/10 text-teal-800 dark:text-teal-200',
    7: 'border-violet-500/30 bg-violet-500/10 text-violet-800 dark:text-violet-200',
};

export function MethodologyStepsTimeline({
    steps,
    localeCode,
}: MethodologyStepsTimelineProps) {
    if (steps.length === 0) {
        return null;
    }

    const copy = getQuestionsCopy(localeCode);
    const orderedSteps = [...steps].sort(
        (first, second) => first.step_order - second.step_order,
    );

    return (
        <section
            className="flex flex-col gap-4 pt-2"
            aria-label={copy.methodologyHeading}
            data-test="methodology-steps-timeline"
        >
            <h4 className="text-sm font-semibold text-foreground">
                {copy.methodologyHeading}
            </h4>

            <ol className="relative ms-3 flex flex-col gap-4 border-s border-border ps-6">
                {orderedSteps.map((step) => {
                    const typeValue = step.methodology_type.value;
                    const badgeLabel = getMethodologyBadgeLabel(
                        typeValue,
                        step.methodology_type.key,
                        localeCode,
                    );
                    const toneClass =
                        METHODOLOGY_TONE_CLASSES[typeValue] ??
                        'border-border bg-muted text-foreground';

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
                                    {copy.stepLabel(step.step_order)}
                                </span>
                                <Badge
                                    variant="outline"
                                    className={cn('font-medium', toneClass)}
                                    data-methodology-type={typeValue}
                                >
                                    <span className="font-mono text-[10px] opacity-75">
                                        #{typeValue}
                                    </span>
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
