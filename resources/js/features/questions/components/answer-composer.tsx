import { Link, useForm, usePage } from '@inertiajs/react';
import { Plus, ShieldAlert, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/shared/components/feedback/input-error';
import { Button } from '@/shared/components/ui/button/button';
import { Checkbox } from '@/shared/components/ui/checkbox/checkbox';
import { Input } from '@/shared/components/ui/input/input';
import { Label } from '@/shared/components/ui/label/label';
import {
    getLocaleDirection,
    resolveLocaleDisplayName,
    type MethodologyTranslationKey,
} from '@/shared/lib/localization';
import { questionsRoutes } from '../api/questions-api';
import type { MethodologyTypeValue } from '../types/question.types';

type ComposerStep = {
    step_order: number;
    methodology_type: MethodologyTypeValue;
    name: string;
    description: string;
};

type AnswerComposerFormData = {
    language_id: string;
    short_answer: string;
    detailed_answer: string;
    publish_immediately: boolean;
    steps: ComposerStep[];
};

const METHODOLOGY_OPTIONS: ReadonlyArray<{
    value: MethodologyTypeValue;
    key: MethodologyTranslationKey;
}> = [
    { value: 1, key: 'descriptive' },
    { value: 2, key: 'experimental' },
    { value: 3, key: 'analytical' },
    { value: 4, key: 'comparative' },
    { value: 5, key: 'historical' },
    { value: 6, key: 'inductive' },
    { value: 7, key: 'deductive' },
];

export function AnswerComposer({ questionId }: { questionId: number }) {
    const { auth, locale } = usePage().props;
    const { t } = useTranslation(['answers', 'methodology', 'common']);

    const currentUser = auth.user;
    const permissions = currentUser?.permissions ?? [];
    const roles = currentUser?.roles ?? [];
    const isSuperAdmin = roles.includes('super-admin');
    const canSubmitAnswer =
        currentUser !== null &&
        currentUser.is_active !== false &&
        (isSuperAdmin ||
            permissions.includes('answers.submit') ||
            permissions.includes('answers.publish'));
    const canPublishOfficial =
        currentUser !== null &&
        currentUser.is_active !== false &&
        (isSuperAdmin || permissions.includes('answers.publish'));

    const availableLanguages = locale?.available ?? [];
    const defaultLanguageId =
        locale?.active?.id ?? availableLanguages[0]?.id ?? '';

    const form = useForm<AnswerComposerFormData>({
        language_id: String(defaultLanguageId),
        short_answer: '',
        detailed_answer: '',
        publish_immediately: false,
        steps: [],
    });

    const selectedLanguage = availableLanguages.find(
        (language) => String(language.id) === form.data.language_id,
    );
    const contentLang = selectedLanguage?.code ?? locale?.active.code ?? 'ar';
    const contentDir = getLocaleDirection(
        contentLang,
        selectedLanguage?.direction ?? locale?.active.direction,
    );

    const errors = form.errors as Record<string, string | undefined>;
    const requiresSteps = canPublishOfficial && form.data.publish_immediately;

    const handleAddStep = () => {
        const nextOrder =
            form.data.steps.length === 0
                ? 1
                : Math.max(...form.data.steps.map((step) => step.step_order)) +
                  1;

        form.setData('steps', [
            ...form.data.steps,
            {
                step_order: nextOrder,
                methodology_type: 1,
                name: '',
                description: '',
            },
        ]);
    };

    const handleRemoveStep = (indexToRemove: number) => {
        form.setData(
            'steps',
            form.data.steps.filter((_, index) => index !== indexToRemove),
        );
    };

    const handleUpdateStep = <K extends keyof ComposerStep>(
        index: number,
        field: K,
        value: ComposerStep[K],
    ) => {
        form.setData(
            'steps',
            form.data.steps.map((step, currentIndex) =>
                currentIndex === index ? { ...step, [field]: value } : step,
            ),
        );
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        form.post(questionsRoutes.storeAnswer.url(questionId), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('short_answer', 'detailed_answer', 'steps');
                form.setData('publish_immediately', false);
            },
        });
    };

    if (currentUser === null) {
        return (
            <section
                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed border-border bg-card/50 p-5 text-sm text-muted-foreground"
                data-test="answer-composer-guest-prompt"
            >
                <span>{t('answers:composer.signInPrompt')}</span>
                <Button variant="outline" size="sm" asChild>
                    <Link href={questionsRoutes.login()}>
                        {t('common:auth.logIn')}
                    </Link>
                </Button>
            </section>
        );
    }

    if (!canSubmitAnswer) {
        return null;
    }

    return (
        <section
            className="flex flex-col gap-5 rounded-xl border border-border bg-card p-6"
            aria-labelledby="answer-composer-heading"
            data-test="answer-composer-section"
        >
            <header className="flex flex-col gap-1.5">
                <h2
                    id="answer-composer-heading"
                    className="text-lg font-semibold text-foreground"
                >
                    {t('answers:composer.heading')}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {t('answers:composer.subtitle')}
                </p>
            </header>

            <aside
                role="status"
                className="flex items-start gap-3 rounded-lg border border-amber-500/35 bg-amber-500/10 p-3.5 text-xs text-foreground"
                data-test="answer-pending-notice"
            >
                <ShieldAlert
                    className="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400"
                    aria-hidden="true"
                />
                <div className="flex flex-col gap-0.5">
                    <p className="font-semibold">
                        {t('answers:composer.pendingNoticeTitle')}
                    </p>
                    <p className="leading-relaxed text-muted-foreground">
                        {t('answers:composer.pendingNoticeBody')}
                    </p>
                </div>
            </aside>

            <form
                onSubmit={handleSubmit}
                className="flex flex-col gap-5"
                data-test="answer-composer-form"
            >
                {availableLanguages.length > 0 && (
                    <div className="grid gap-1.5 sm:max-w-xs">
                        <Label htmlFor="answer-language-id">
                            {t('answers:composer.languageLabel')}
                        </Label>
                        <select
                            id="answer-language-id"
                            name="language_id"
                            required
                            value={form.data.language_id}
                            onChange={(event) =>
                                form.setData('language_id', event.target.value)
                            }
                            className="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm text-foreground shadow-xs focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                            data-test="answer-language-select"
                        >
                            {availableLanguages.map((language) => (
                                <option
                                    key={language.id ?? language.code}
                                    value={String(language.id ?? '')}
                                >
                                    {resolveLocaleDisplayName(
                                        language.code,
                                        availableLanguages,
                                    )}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.language_id} />
                    </div>
                )}

                <div className="grid gap-1.5">
                    <Label htmlFor="answer-short-body">
                        {t('answers:composer.shortAnswerLabel')}
                    </Label>
                    <textarea
                        id="answer-short-body"
                        name="short_answer"
                        required
                        rows={3}
                        lang={contentLang}
                        dir={contentDir}
                        value={form.data.short_answer}
                        onChange={(event) =>
                            form.setData('short_answer', event.target.value)
                        }
                        placeholder={t(
                            'answers:composer.shortAnswerPlaceholder',
                        )}
                        className="flex min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm leading-relaxed text-foreground shadow-xs transition-colors placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                        data-test="answer-short-input"
                    />
                    <InputError message={errors.short_answer} />
                </div>

                <div className="grid gap-1.5">
                    <Label htmlFor="answer-detailed-body">
                        {t('answers:composer.detailedAnswerLabel')}
                    </Label>
                    <textarea
                        id="answer-detailed-body"
                        name="detailed_answer"
                        required
                        rows={6}
                        lang={contentLang}
                        dir={contentDir}
                        value={form.data.detailed_answer}
                        onChange={(event) =>
                            form.setData('detailed_answer', event.target.value)
                        }
                        placeholder={t(
                            'answers:composer.detailedAnswerPlaceholder',
                        )}
                        className="flex min-h-36 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm leading-relaxed text-foreground shadow-xs transition-colors placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                        data-test="answer-detailed-input"
                    />
                    <p className="text-xs text-muted-foreground">
                        {t('answers:composer.detailedAnswerHint')}
                    </p>
                    <InputError message={errors.detailed_answer} />
                </div>

                {/* Dynamic 7-Methodology Steps Builder */}
                <div className="flex flex-col gap-3 rounded-lg border border-border bg-muted/20 p-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-col gap-0.5">
                            <h3 className="text-sm font-semibold text-foreground">
                                {t('answers:composer.stepsHeading')}
                            </h3>
                            <p className="text-xs text-muted-foreground">
                                {requiresSteps
                                    ? t('answers:composer.stepsRequiredHint')
                                    : t('answers:composer.stepsOptionalHint')}
                            </p>
                        </div>

                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={handleAddStep}
                            className="gap-1.5"
                            data-test="add-methodology-step-button"
                        >
                            <Plus className="size-3.5" aria-hidden="true" />
                            <span>{t('answers:composer.addStep')}</span>
                        </Button>
                    </div>

                    <InputError message={errors.steps} />

                    {form.data.steps.length > 0 && (
                        <div className="flex flex-col gap-4">
                            {form.data.steps.map((step, index) => (
                                <div
                                    key={index}
                                    className="flex flex-col gap-3 rounded-lg border border-border bg-background p-4"
                                    data-test={`methodology-step-row-${index}`}
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-xs font-semibold text-foreground">
                                            {t('answers:composer.stepNumber', {
                                                number: step.step_order,
                                            })}
                                        </span>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                handleRemoveStep(index)
                                            }
                                            className="h-7 gap-1 px-2 text-xs text-destructive hover:text-destructive"
                                            data-test={`remove-methodology-step-${index}`}
                                        >
                                            <Trash2
                                                className="size-3"
                                                aria-hidden="true"
                                            />
                                            <span>
                                                {t(
                                                    'answers:composer.removeStep',
                                                )}
                                            </span>
                                        </Button>
                                    </div>

                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-12">
                                        <div className="grid gap-1.5 sm:col-span-3">
                                            <Label
                                                htmlFor={`step-order-${index}`}
                                            >
                                                {t(
                                                    'answers:composer.stepOrderLabel',
                                                )}
                                            </Label>
                                            <Input
                                                id={`step-order-${index}`}
                                                type="number"
                                                min={1}
                                                required
                                                value={step.step_order}
                                                onChange={(event) =>
                                                    handleUpdateStep(
                                                        index,
                                                        'step_order',
                                                        Math.max(
                                                            1,
                                                            Number(
                                                                event.target
                                                                    .value,
                                                            ) || 1,
                                                        ),
                                                    )
                                                }
                                                data-test={`step-order-input-${index}`}
                                            />
                                            <InputError
                                                message={
                                                    errors[
                                                        `steps.${index}.step_order`
                                                    ]
                                                }
                                            />
                                        </div>

                                        <div className="grid gap-1.5 sm:col-span-9">
                                            <Label
                                                htmlFor={`step-type-${index}`}
                                            >
                                                {t(
                                                    'answers:composer.methodologyTypeLabel',
                                                )}
                                            </Label>
                                            <select
                                                id={`step-type-${index}`}
                                                value={step.methodology_type}
                                                onChange={(event) =>
                                                    handleUpdateStep(
                                                        index,
                                                        'methodology_type',
                                                        Number(
                                                            event.target.value,
                                                        ) as MethodologyTypeValue,
                                                    )
                                                }
                                                className="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm text-foreground shadow-xs focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                                                data-test={`step-methodology-select-${index}`}
                                            >
                                                {METHODOLOGY_OPTIONS.map(
                                                    (option) => (
                                                        <option
                                                            key={option.value}
                                                            value={option.value}
                                                        >
                                                            {t(
                                                                `methodology:${option.key}`,
                                                            )}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                            <InputError
                                                message={
                                                    errors[
                                                        `steps.${index}.methodology_type`
                                                    ]
                                                }
                                            />
                                        </div>
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor={`step-name-${index}`}>
                                            {t(
                                                'answers:composer.stepNameLabel',
                                            )}
                                        </Label>
                                        <Input
                                            id={`step-name-${index}`}
                                            type="text"
                                            required
                                            maxLength={255}
                                            lang={contentLang}
                                            dir={contentDir}
                                            value={step.name}
                                            onChange={(event) =>
                                                handleUpdateStep(
                                                    index,
                                                    'name',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder={t(
                                                'answers:composer.stepNamePlaceholder',
                                            )}
                                            data-test={`step-name-input-${index}`}
                                        />
                                        <InputError
                                            message={
                                                errors[`steps.${index}.name`]
                                            }
                                        />
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label
                                            htmlFor={`step-description-${index}`}
                                        >
                                            {t(
                                                'answers:composer.stepDescriptionLabel',
                                            )}
                                        </Label>
                                        <textarea
                                            id={`step-description-${index}`}
                                            required
                                            rows={3}
                                            lang={contentLang}
                                            dir={contentDir}
                                            value={step.description}
                                            onChange={(event) =>
                                                handleUpdateStep(
                                                    index,
                                                    'description',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder={t(
                                                'answers:composer.stepDescriptionPlaceholder',
                                            )}
                                            className="flex min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm leading-relaxed text-foreground shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                            data-test={`step-description-input-${index}`}
                                        />
                                        <InputError
                                            message={
                                                errors[
                                                    `steps.${index}.description`
                                                ]
                                            }
                                        />
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>

                {canPublishOfficial && (
                    <div className="flex items-start gap-2.5 rounded-lg border border-border bg-muted/20 p-3.5">
                        <Checkbox
                            id="answer-publish-immediately"
                            checked={form.data.publish_immediately}
                            onCheckedChange={(checked) =>
                                form.setData(
                                    'publish_immediately',
                                    checked === true,
                                )
                            }
                            data-test="answer-publish-immediately-checkbox"
                        />
                        <div className="grid gap-0.5 leading-none">
                            <Label
                                htmlFor="answer-publish-immediately"
                                className="text-sm font-medium"
                            >
                                {t('answers:composer.publishImmediatelyLabel')}
                            </Label>
                            <p className="text-xs text-muted-foreground">
                                {t('answers:composer.publishImmediatelyHint')}
                            </p>
                        </div>
                    </div>
                )}

                <div className="flex justify-end">
                    <Button
                        type="submit"
                        disabled={form.processing}
                        data-test="submit-answer-button"
                    >
                        {form.processing
                            ? t('answers:composer.submittingButton')
                            : requiresSteps
                              ? t('answers:composer.publishButton')
                              : t('answers:composer.submitButton')}
                    </Button>
                </div>
            </form>
        </section>
    );
}
