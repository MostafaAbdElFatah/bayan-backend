import { useForm, usePage } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/shared/components/feedback/input-error';
import { Button } from '@/shared/components/ui/button/button';
import { Input } from '@/shared/components/ui/input/input';
import { Label } from '@/shared/components/ui/label/label';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/shared/components/ui/sheet/sheet';
import {
    DEFAULT_LOCALE,
    getLocaleDirection,
    resolveLocaleDisplayName,
} from '@/shared/lib/localization';
import { cn } from '@/shared/lib/utils';
import type { SharedLanguage } from '@/shared/types';
import { versionsRoutes } from '../api/versions-api';
import type { VersionProposalTarget } from '../types/version.types';

type ProposalMode = 'edit' | 'translate';

type ProposalFormData = {
    versionable_type: 'question_translation' | 'answer_translation';
    versionable_id: number | null;
    parent_id: number | null;
    base_version_id: number | null;
    snapshot: Record<string, string | number>;
};

export type SuggestVersionProposalDrawerProps = {
    target: VersionProposalTarget | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    initialMode?: ProposalMode;
    canProposeEdits: boolean;
    canSubmitTranslations: boolean;
};

function resolveUntranslatedLanguages(
    availableLanguages: readonly SharedLanguage[],
    existingLanguageCodes: readonly string[],
): SharedLanguage[] {
    const normalizedExisting = new Set(
        existingLanguageCodes.map((code) => code.trim().toLowerCase()),
    );

    return availableLanguages.filter(
        (language) =>
            language.id !== undefined &&
            !normalizedExisting.has(language.code.trim().toLowerCase()),
    );
}

export function SuggestVersionProposalDrawer({
    target,
    open,
    onOpenChange,
    initialMode = 'edit',
    canProposeEdits,
    canSubmitTranslations,
}: SuggestVersionProposalDrawerProps) {
    const { locale } = usePage().props;
    const { t, i18n: activeI18n } = useTranslation('common');

    const availableLanguages = locale?.available ?? [];
    const activeCode =
        locale?.active.code ?? activeI18n.resolvedLanguage ?? DEFAULT_LOCALE;
    const uiDirection = getLocaleDirection(
        activeCode,
        locale?.active.direction,
    );
    const isRtl = uiDirection === 'rtl';

    const untranslatedLanguages = target
        ? resolveUntranslatedLanguages(
              availableLanguages,
              target.existingLanguageCodes,
          )
        : [];
    const canEditTarget =
        target !== null && canProposeEdits && target.baseVersionId !== null;
    const canTranslateTarget =
        target !== null &&
        canSubmitTranslations &&
        untranslatedLanguages.length > 0;

    const [mode, setMode] = useState<ProposalMode>(initialMode);
    const [selectedTranslationLanguageId, setSelectedTranslationLanguageId] =
        useState<string>('');
    const [title, setTitle] = useState('');
    const [body, setBody] = useState('');
    const [shortAnswer, setShortAnswer] = useState('');
    const [detailedAnswer, setDetailedAnswer] = useState('');

    const form = useForm<ProposalFormData>({
        versionable_type: target?.kind ?? 'question_translation',
        versionable_id: target?.translationId ?? null,
        parent_id: null,
        base_version_id: target?.baseVersionId ?? null,
        snapshot: {},
    });

    const currentTargetLanguage = target
        ? availableLanguages.find(
              (language) =>
                  language.code.toLowerCase() ===
                  target.currentLanguageCode.toLowerCase(),
          )
        : undefined;

    useEffect(() => {
        if (!target || !open) {
            return;
        }

        const resolvedMode: ProposalMode =
            initialMode === 'translate' && canTranslateTarget
                ? 'translate'
                : canEditTarget
                  ? 'edit'
                  : canTranslateTarget
                    ? 'translate'
                    : initialMode;

        setMode(resolvedMode);
        setSelectedTranslationLanguageId(
            String(untranslatedLanguages[0]?.id ?? ''),
        );

        if (target.kind === 'question_translation') {
            setTitle(resolvedMode === 'edit' ? target.initialTitle : '');
            setBody(resolvedMode === 'edit' ? target.initialBody : '');
        } else {
            setShortAnswer(
                resolvedMode === 'edit' ? target.initialShortAnswer : '',
            );
            setDetailedAnswer(
                resolvedMode === 'edit' ? target.initialDetailedAnswer : '',
            );
        }

        form.clearErrors();
    }, [open, target, initialMode, canEditTarget, canTranslateTarget]);

    const handleSwitchMode = (nextMode: ProposalMode) => {
        setMode(nextMode);
        form.clearErrors();

        if (!target) {
            return;
        }

        if (target.kind === 'question_translation') {
            setTitle(nextMode === 'edit' ? target.initialTitle : '');
            setBody(nextMode === 'edit' ? target.initialBody : '');
        } else {
            setShortAnswer(
                nextMode === 'edit' ? target.initialShortAnswer : '',
            );
            setDetailedAnswer(
                nextMode === 'edit' ? target.initialDetailedAnswer : '',
            );
        }
    };

    const effectiveLanguage =
        mode === 'edit'
            ? currentTargetLanguage
            : untranslatedLanguages.find(
                  (language) =>
                      String(language.id) === selectedTranslationLanguageId,
              );

    const contentLang =
        effectiveLanguage?.code ?? target?.currentLanguageCode ?? activeCode;
    const contentDir = getLocaleDirection(
        contentLang,
        effectiveLanguage?.direction,
    );

    const effectiveLanguageId = Number(
        mode === 'edit'
            ? (currentTargetLanguage?.id ?? locale?.active.id ?? 0)
            : selectedTranslationLanguageId,
    );

    useEffect(() => {
        if (!target) {
            return;
        }

        const snapshot: Record<string, string | number> =
            target.kind === 'question_translation'
                ? {
                      language_id: effectiveLanguageId,
                      title,
                      body,
                  }
                : {
                      language_id: effectiveLanguageId,
                      short_answer: shortAnswer,
                      detailed_answer: detailedAnswer,
                  };

        form.setData({
            versionable_type: target.kind,
            versionable_id: mode === 'edit' ? target.translationId : null,
            parent_id: mode === 'translate' ? target.parentId : null,
            base_version_id: mode === 'edit' ? target.baseVersionId : null,
            snapshot,
        });
    }, [
        target,
        mode,
        effectiveLanguageId,
        title,
        body,
        shortAnswer,
        detailedAnswer,
    ]);

    const errors = form.errors as Record<string, string | undefined>;
    const canSubmitCurrentMode =
        mode === 'edit'
            ? canEditTarget && effectiveLanguageId > 0
            : canTranslateTarget && effectiveLanguageId > 0;

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (!canSubmitCurrentMode) {
            return;
        }

        form.post(versionsRoutes.store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                onOpenChange(false);
            },
        });
    };

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                side={isRtl ? 'left' : 'right'}
                className="flex w-full flex-col gap-5 overflow-y-auto p-6 sm:max-w-lg"
                data-test="suggest-version-proposal-drawer"
            >
                <SheetHeader className="p-0 text-start">
                    <SheetTitle>
                        {mode === 'translate'
                            ? t('versions.drawer.translateTitle')
                            : t('versions.drawer.editTitle')}
                    </SheetTitle>
                    <SheetDescription>
                        {t('versions.drawer.description')}
                    </SheetDescription>
                </SheetHeader>

                {canProposeEdits && canSubmitTranslations && (
                    <div
                        role="tablist"
                        className="grid grid-cols-2 gap-1 rounded-lg border border-border bg-muted/50 p-1"
                        data-test="proposal-mode-tabs"
                    >
                        <button
                            type="button"
                            role="tab"
                            aria-selected={mode === 'edit'}
                            onClick={() => handleSwitchMode('edit')}
                            className={cn(
                                'rounded-md px-3 py-1.5 text-xs font-medium transition-colors',
                                mode === 'edit'
                                    ? 'bg-background text-foreground shadow-xs'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                            data-test="proposal-mode-edit-tab"
                        >
                            {t('versions.drawer.modeEditTab')}
                        </button>
                        <button
                            type="button"
                            role="tab"
                            aria-selected={mode === 'translate'}
                            onClick={() => handleSwitchMode('translate')}
                            className={cn(
                                'rounded-md px-3 py-1.5 text-xs font-medium transition-colors',
                                mode === 'translate'
                                    ? 'bg-background text-foreground shadow-xs'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                            data-test="proposal-mode-translate-tab"
                        >
                            {t('versions.drawer.modeTranslateTab')}
                        </button>
                    </div>
                )}

                <aside
                    role="status"
                    className="flex items-start gap-3 rounded-lg border border-amber-500/35 bg-amber-500/10 p-3.5 text-xs text-foreground"
                    data-test="version-proposal-pending-notice"
                >
                    <ShieldAlert
                        className="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400"
                        aria-hidden="true"
                    />
                    <div className="flex flex-col gap-0.5">
                        <p className="font-semibold">
                            {t('versions.drawer.pendingNoticeTitle')}
                        </p>
                        <p className="leading-relaxed text-muted-foreground">
                            {t('versions.drawer.pendingNoticeBody')}
                        </p>
                    </div>
                </aside>

                {mode === 'edit' && !canEditTarget ? (
                    <p
                        className="rounded-lg border border-dashed border-border bg-muted/30 p-4 text-xs leading-relaxed text-muted-foreground"
                        data-test="missing-base-version-notice"
                    >
                        {t('versions.drawer.missingBaseVersionNotice')}
                    </p>
                ) : mode === 'translate' &&
                  untranslatedLanguages.length === 0 ? (
                    <p
                        className="rounded-lg border border-dashed border-border bg-muted/30 p-4 text-xs leading-relaxed text-muted-foreground"
                        data-test="no-untranslated-languages-notice"
                    >
                        {t('versions.drawer.noUntranslatedLanguages')}
                    </p>
                ) : (
                    <form
                        onSubmit={handleSubmit}
                        className="flex flex-1 flex-col gap-4"
                        data-test="version-proposal-form"
                    >
                        {mode === 'translate' && (
                            <div className="grid gap-1.5">
                                <Label htmlFor="proposal-target-language">
                                    {t('versions.drawer.targetLanguageLabel')}
                                </Label>
                                <select
                                    id="proposal-target-language"
                                    required
                                    value={selectedTranslationLanguageId}
                                    onChange={(event) =>
                                        setSelectedTranslationLanguageId(
                                            event.target.value,
                                        )
                                    }
                                    className="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm text-foreground shadow-xs focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none"
                                    data-test="proposal-language-select"
                                >
                                    {untranslatedLanguages.map((language) => (
                                        <option
                                            key={language.id}
                                            value={String(language.id)}
                                        >
                                            {resolveLocaleDisplayName(
                                                language.code,
                                                availableLanguages,
                                            )}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    message={errors['snapshot.language_id']}
                                />
                            </div>
                        )}

                        {target?.kind === 'question_translation' ? (
                            <>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="proposal-question-title">
                                        {t('versions.drawer.titleLabel')}
                                    </Label>
                                    <Input
                                        id="proposal-question-title"
                                        type="text"
                                        required
                                        maxLength={255}
                                        lang={contentLang}
                                        dir={contentDir}
                                        value={title}
                                        onChange={(event) =>
                                            setTitle(event.target.value)
                                        }
                                        data-test="proposal-title-input"
                                    />
                                    <InputError
                                        message={errors['snapshot.title']}
                                    />
                                </div>

                                <div className="grid gap-1.5">
                                    <Label htmlFor="proposal-question-body">
                                        {t('versions.drawer.bodyLabel')}
                                    </Label>
                                    <textarea
                                        id="proposal-question-body"
                                        required
                                        rows={7}
                                        lang={contentLang}
                                        dir={contentDir}
                                        value={body}
                                        onChange={(event) =>
                                            setBody(event.target.value)
                                        }
                                        className="flex min-h-36 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm leading-relaxed text-foreground shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                        data-test="proposal-body-input"
                                    />
                                    <InputError
                                        message={errors['snapshot.body']}
                                    />
                                </div>
                            </>
                        ) : (
                            <>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="proposal-short-answer">
                                        {t('versions.drawer.shortAnswerLabel')}
                                    </Label>
                                    <textarea
                                        id="proposal-short-answer"
                                        required
                                        rows={3}
                                        lang={contentLang}
                                        dir={contentDir}
                                        value={shortAnswer}
                                        onChange={(event) =>
                                            setShortAnswer(event.target.value)
                                        }
                                        className="flex min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm leading-relaxed text-foreground shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                        data-test="proposal-short-answer-input"
                                    />
                                    <InputError
                                        message={
                                            errors['snapshot.short_answer']
                                        }
                                    />
                                </div>

                                <div className="grid gap-1.5">
                                    <Label htmlFor="proposal-detailed-answer">
                                        {t(
                                            'versions.drawer.detailedAnswerLabel',
                                        )}
                                    </Label>
                                    <textarea
                                        id="proposal-detailed-answer"
                                        required
                                        rows={7}
                                        lang={contentLang}
                                        dir={contentDir}
                                        value={detailedAnswer}
                                        onChange={(event) =>
                                            setDetailedAnswer(
                                                event.target.value,
                                            )
                                        }
                                        className="flex min-h-36 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm leading-relaxed text-foreground shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                        data-test="proposal-detailed-answer-input"
                                    />
                                    <InputError
                                        message={
                                            errors['snapshot.detailed_answer']
                                        }
                                    />
                                </div>
                            </>
                        )}

                        <InputError
                            message={
                                errors.base_version_id ??
                                errors.versionable_id ??
                                errors.parent_id
                            }
                        />

                        <SheetFooter className="mt-auto flex-row justify-end gap-2 p-0 pt-2">
                            <SheetClose asChild>
                                <Button type="button" variant="secondary">
                                    {t('versions.drawer.cancelButton')}
                                </Button>
                            </SheetClose>
                            <Button
                                type="submit"
                                disabled={
                                    form.processing || !canSubmitCurrentMode
                                }
                                data-test="submit-version-proposal-button"
                            >
                                {form.processing
                                    ? t('versions.drawer.submittingButton')
                                    : mode === 'translate'
                                      ? t(
                                            'versions.drawer.submitTranslationButton',
                                        )
                                      : t('versions.drawer.submitEditButton')}
                            </Button>
                        </SheetFooter>
                    </form>
                )}
            </SheetContent>
        </Sheet>
    );
}
