import { AlertCircle, AlertTriangle, Check, Copy } from 'lucide-react';
import type { KeyboardEvent, UIEvent } from 'react';
import { useMemo, useRef, useState } from 'react';
import { cn } from '@/shared/lib/utils';
import {
    tokenizeDbmlDocument,
    type TokenType,
} from '../services/dbml-highlighter';
import type { DbmlDiagnostic } from '../types/dbml';

interface DbmlEditorProps {
    value: string;
    onChange: (nextValue: string) => void;
    diagnostics: DbmlDiagnostic[];
    className?: string;
}

const TOKEN_CLASSES: Record<TokenType, string> = {
    plain: 'text-foreground',
    comment: 'text-muted-foreground italic',
    'frontmatter-fence': 'text-fuchsia-600 dark:text-fuchsia-400 font-semibold',
    'frontmatter-key': 'text-sky-700 dark:text-sky-400 font-medium',
    'frontmatter-value': 'text-amber-700 dark:text-amber-300',
    keyword: 'text-violet-700 dark:text-violet-400 font-semibold',
    'setting-key': 'text-cyan-700 dark:text-cyan-400',
    string: 'text-emerald-700 dark:text-emerald-400',
    number: 'text-orange-600 dark:text-orange-400',
    operator: 'text-rose-600 dark:text-rose-400 font-bold',
    type: 'text-blue-700 dark:text-blue-400',
    punctuation: 'text-muted-foreground',
};

const AUTO_CLOSE_PAIRS: Record<string, string> = {
    '{': '}',
    '[': ']',
    '(': ')',
    '"': '"',
    "'": "'",
};

export function DbmlEditor({
    value,
    onChange,
    diagnostics,
    className,
}: DbmlEditorProps) {
    const textareaRef = useRef<HTMLTextAreaElement>(null);
    const highlightRef = useRef<HTMLPreElement>(null);
    const gutterRef = useRef<HTMLDivElement>(null);
    const [copied, setCopied] = useState(false);

    const tokenLines = useMemo(() => tokenizeDbmlDocument(value), [value]);

    const diagnosticByLine = useMemo(() => {
        const map = new Map<number, DbmlDiagnostic>();

        for (const diag of diagnostics) {
            const existing = map.get(diag.line);

            if (!existing || diag.severity === 'error') {
                map.set(diag.line, diag);
            }
        }

        return map;
    }, [diagnostics]);

    const errorCount = diagnostics.filter((d) => d.severity === 'error').length;
    const warningCount = diagnostics.filter(
        (d) => d.severity === 'warning',
    ).length;

    const handleScroll = (event: UIEvent<HTMLTextAreaElement>) => {
        const { scrollTop, scrollLeft } = event.currentTarget;

        if (highlightRef.current) {
            highlightRef.current.scrollTop = scrollTop;
            highlightRef.current.scrollLeft = scrollLeft;
        }

        if (gutterRef.current) {
            gutterRef.current.scrollTop = scrollTop;
        }
    };

    const handleKeyDown = (event: KeyboardEvent<HTMLTextAreaElement>) => {
        const textarea = event.currentTarget;
        const { selectionStart, selectionEnd } = textarea;

        if (event.key === 'Tab') {
            event.preventDefault();
            const indent = '  ';

            if (selectionStart === selectionEnd) {
                const next =
                    value.slice(0, selectionStart) +
                    indent +
                    value.slice(selectionEnd);
                onChange(next);
                requestAnimationFrame(() => {
                    textarea.selectionStart = selectionStart + indent.length;
                    textarea.selectionEnd = selectionStart + indent.length;
                });
                return;
            }

            const lineStart = value.lastIndexOf('\n', selectionStart - 1) + 1;
            const selected = value.slice(lineStart, selectionEnd);
            const updatedLines = selected.split('\n').map((line) => {
                if (event.shiftKey) {
                    return line.startsWith(indent) ? line.slice(2) : line;
                }

                return `${indent}${line}`;
            });
            const updated = updatedLines.join('\n');
            onChange(
                value.slice(0, lineStart) + updated + value.slice(selectionEnd),
            );
            requestAnimationFrame(() => {
                textarea.selectionStart = lineStart;
                textarea.selectionEnd = lineStart + updated.length;
            });
            return;
        }

        if (event.key === 'Enter' && selectionStart === selectionEnd) {
            const lineStart = value.lastIndexOf('\n', selectionStart - 1) + 1;
            const currentLine = value.slice(lineStart, selectionStart);
            const baseIndent = currentLine.match(/^\s*/)?.[0] ?? '';
            const trimmedEnd = currentLine.trimEnd();
            const nextChar = value[selectionStart];

            if (trimmedEnd.endsWith('{') && nextChar === '}') {
                event.preventDefault();
                const insertion = `\n${baseIndent}  \n${baseIndent}`;
                const next =
                    value.slice(0, selectionStart) +
                    insertion +
                    value.slice(selectionEnd);
                onChange(next);
                requestAnimationFrame(() => {
                    const cursor = selectionStart + baseIndent.length + 3;
                    textarea.selectionStart = cursor;
                    textarea.selectionEnd = cursor;
                });
                return;
            }

            if (trimmedEnd.endsWith('{') || trimmedEnd.endsWith('[')) {
                event.preventDefault();
                const insertion = `\n${baseIndent}  `;
                const next =
                    value.slice(0, selectionStart) +
                    insertion +
                    value.slice(selectionEnd);
                onChange(next);
                requestAnimationFrame(() => {
                    const cursor = selectionStart + insertion.length;
                    textarea.selectionStart = cursor;
                    textarea.selectionEnd = cursor;
                });
                return;
            }

            if (baseIndent.length > 0) {
                event.preventDefault();
                const insertion = `\n${baseIndent}`;
                const next =
                    value.slice(0, selectionStart) +
                    insertion +
                    value.slice(selectionEnd);
                onChange(next);
                requestAnimationFrame(() => {
                    const cursor = selectionStart + insertion.length;
                    textarea.selectionStart = cursor;
                    textarea.selectionEnd = cursor;
                });
            }
            return;
        }

        const closing = AUTO_CLOSE_PAIRS[event.key];

        if (
            closing &&
            !event.metaKey &&
            !event.ctrlKey &&
            !event.altKey &&
            selectionStart === selectionEnd
        ) {
            const nextChar = value[selectionStart];

            if (
                (event.key === '"' || event.key === "'") &&
                nextChar === event.key
            ) {
                event.preventDefault();
                requestAnimationFrame(() => {
                    textarea.selectionStart = selectionStart + 1;
                    textarea.selectionEnd = selectionStart + 1;
                });
                return;
            }

            if (event.key === '{' || event.key === '[' || event.key === '(') {
                event.preventDefault();
                const next =
                    value.slice(0, selectionStart) +
                    event.key +
                    closing +
                    value.slice(selectionEnd);
                onChange(next);
                requestAnimationFrame(() => {
                    textarea.selectionStart = selectionStart + 1;
                    textarea.selectionEnd = selectionStart + 1;
                });
            }
        }
    };

    const jumpToLine = (lineNumber: number) => {
        const textarea = textareaRef.current;

        if (!textarea) {
            return;
        }

        const lines = value.split('\n');
        let offset = 0;

        for (let i = 0; i < Math.min(lineNumber - 1, lines.length); i += 1) {
            offset += lines[i].length + 1;
        }

        textarea.focus();
        textarea.selectionStart = offset;
        textarea.selectionEnd = offset;

        const targetScroll = Math.max(0, (lineNumber - 4) * 22);
        textarea.scrollTop = targetScroll;
    };

    const handleCopy = async () => {
        await navigator.clipboard.writeText(value);
        setCopied(true);
        window.setTimeout(() => setCopied(false), 1500);
    };

    return (
        <div
            className={cn(
                'flex h-full min-h-0 flex-col overflow-hidden rounded-lg border bg-card',
                className,
            )}
            dir="ltr"
        >
            <div className="flex items-center justify-between border-b bg-muted/40 px-3 py-1.5 text-xs">
                <div className="flex items-center gap-2 font-mono text-muted-foreground">
                    <span className="font-semibold text-foreground">
                        schema.dbml
                    </span>
                    <span>•</span>
                    <span>{tokenLines.length} lines</span>
                </div>
                <button
                    type="button"
                    onClick={() => void handleCopy()}
                    className="inline-flex items-center gap-1 rounded px-2 py-0.5 text-xs text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                >
                    {copied ? (
                        <>
                            <Check className="size-3 text-emerald-500" />
                            <span>Copied</span>
                        </>
                    ) : (
                        <>
                            <Copy className="size-3" />
                            <span>Copy</span>
                        </>
                    )}
                </button>
            </div>

            <div className="relative flex min-h-0 flex-1 overflow-hidden font-mono text-[13px] leading-[22px]">
                <div
                    ref={gutterRef}
                    aria-hidden="true"
                    className="w-12 shrink-0 overflow-hidden border-r bg-muted/25 py-3 pr-2 text-right select-none"
                >
                    {tokenLines.map((_, index) => {
                        const lineNum = index + 1;
                        const diag = diagnosticByLine.get(lineNum);

                        return (
                            <div
                                key={lineNum}
                                className={cn(
                                    'h-[22px] text-[11px] leading-[22px]',
                                    diag?.severity === 'error'
                                        ? 'font-bold text-destructive'
                                        : diag?.severity === 'warning'
                                          ? 'font-semibold text-amber-600 dark:text-amber-400'
                                          : 'text-muted-foreground/70',
                                )}
                            >
                                {lineNum}
                            </div>
                        );
                    })}
                </div>

                <div className="relative min-w-0 flex-1 overflow-hidden">
                    <pre
                        ref={highlightRef}
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-0 m-0 overflow-hidden px-3 py-3 whitespace-pre"
                    >
                        {tokenLines.map((tokens, lineIndex) => {
                            const lineNum = lineIndex + 1;
                            const diag = diagnosticByLine.get(lineNum);

                            return (
                                <div
                                    key={lineNum}
                                    className={cn(
                                        'h-[22px] min-w-max',
                                        diag?.severity === 'error' &&
                                            'bg-destructive/10',
                                        diag?.severity === 'warning' &&
                                            'bg-amber-500/10',
                                    )}
                                >
                                    {tokens.length === 0
                                        ? ' '
                                        : tokens.map((token, tokenIndex) => (
                                              <span
                                                  key={tokenIndex}
                                                  className={
                                                      TOKEN_CLASSES[token.type]
                                                  }
                                              >
                                                  {token.text}
                                              </span>
                                          ))}
                                </div>
                            );
                        })}
                    </pre>

                    <textarea
                        ref={textareaRef}
                        value={value}
                        onChange={(event) => onChange(event.target.value)}
                        onScroll={handleScroll}
                        onKeyDown={handleKeyDown}
                        spellCheck={false}
                        autoCapitalize="off"
                        autoComplete="off"
                        autoCorrect="off"
                        aria-label="DBML source editor"
                        className="absolute inset-0 h-full w-full resize-none overflow-auto bg-transparent px-3 py-3 font-mono text-[13px] leading-[22px] whitespace-pre text-transparent caret-foreground outline-none selection:bg-primary/25"
                    />
                </div>
            </div>

            <div className="border-t bg-muted/30 px-3 py-1.5 text-xs">
                {diagnostics.length === 0 ? (
                    <div className="flex items-center gap-1.5 text-emerald-600 dark:text-emerald-400">
                        <Check className="size-3.5" />
                        <span>Valid DBML syntax</span>
                    </div>
                ) : (
                    <div className="max-h-24 space-y-1 overflow-y-auto">
                        <div className="flex items-center gap-3 text-[11px] font-medium text-muted-foreground">
                            {errorCount > 0 && (
                                <span className="text-destructive">
                                    {errorCount}{' '}
                                    {errorCount === 1 ? 'error' : 'errors'}
                                </span>
                            )}
                            {warningCount > 0 && (
                                <span className="text-amber-600 dark:text-amber-400">
                                    {warningCount}{' '}
                                    {warningCount === 1
                                        ? 'warning'
                                        : 'warnings'}
                                </span>
                            )}
                        </div>
                        {diagnostics.slice(0, 6).map((diag, idx) => (
                            <button
                                key={`${diag.line}-${idx}`}
                                type="button"
                                onClick={() => jumpToLine(diag.line)}
                                className="flex w-full items-start gap-1.5 rounded px-1 py-0.5 text-left hover:bg-accent"
                            >
                                {diag.severity === 'error' ? (
                                    <AlertCircle className="mt-0.5 size-3.5 shrink-0 text-destructive" />
                                ) : (
                                    <AlertTriangle className="mt-0.5 size-3.5 shrink-0 text-amber-500" />
                                )}
                                <span className="font-mono text-muted-foreground">
                                    L{diag.line}:
                                </span>
                                <span className="truncate text-foreground">
                                    {diag.message}
                                </span>
                            </button>
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
}
