import { Database, Loader2, ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { Button } from '@/shared/components/ui/button/button';
import { Checkbox } from '@/shared/components/ui/checkbox/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/shared/components/ui/dialog/dialog';
import { Input } from '@/shared/components/ui/input/input';
import { Label } from '@/shared/components/ui/label/label';
import { cn } from '@/shared/lib/utils';
import type {
    DefaultConnectionInfo,
    GenerateDbmlResponse,
} from '../types/dbml';

interface DbConnectDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    defaultConnection: DefaultConnectionInfo;
    generateUrl: string;
    onGenerated: (result: GenerateDbmlResponse) => void;
}

function readCsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    if (match?.[1]) {
        return decodeURIComponent(match[1]);
    }

    const meta = document.querySelector<HTMLMetaElement>(
        'meta[name="csrf-token"]',
    );

    return meta?.content ?? '';
}

export function DbConnectDialog({
    open,
    onOpenChange,
    defaultConnection,
    generateUrl,
    onGenerated,
}: DbConnectDialogProps) {
    const [mode, setMode] = useState<'default' | 'custom'>('default');
    const [driver, setDriver] = useState<'pgsql' | 'mysql' | 'sqlite'>('pgsql');
    const [connectionUrl, setConnectionUrl] = useState('');
    const [schema, setSchema] = useState('');
    const [includeSystemTables, setIncludeSystemTables] = useState(false);
    const [includeIndexes, setIncludeIndexes] = useState(true);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const handleSubmit = async (event: FormEvent) => {
        event.preventDefault();
        setLoading(true);
        setError(null);

        try {
            const response = await fetch(generateUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': readCsrfToken(),
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    mode,
                    driver: mode === 'custom' ? driver : undefined,
                    connection_url:
                        mode === 'custom' ? connectionUrl.trim() : undefined,
                    schema: schema.trim() !== '' ? schema.trim() : undefined,
                    include_system_tables: includeSystemTables,
                    include_indexes: includeIndexes,
                }),
            });

            const payload = (await response.json()) as GenerateDbmlResponse & {
                message?: string;
                errors?: Record<string, string[]>;
            };

            if (!response.ok) {
                const firstError =
                    payload.errors &&
                    Object.values(payload.errors)[0]?.[0];
                setError(
                    firstError ??
                        payload.message ??
                        'Failed to introspect database schema.',
                );
                return;
            }

            onGenerated(payload);
            onOpenChange(false);
        } catch {
            setError(
                'Network error while connecting to the schema generator endpoint.',
            );
        } finally {
            setLoading(false);
        }
    };

    const urlPlaceholder =
        driver === 'pgsql'
            ? 'pgsql://readonly_user:pass@127.0.0.1:5432/mydb?sslmode=prefer'
            : driver === 'mysql'
              ? 'mysql://readonly_user:pass@127.0.0.1:3306/mydb'
              : '/absolute/path/to/database.sqlite';

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <Database className="size-4 text-primary" />
                        <span>Generate DBML from Database</span>
                    </DialogTitle>
                    <DialogDescription>
                        Introspect tables, columns, primary keys, indexes,
                        foreign keys, and enums in read-only mode.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={(e) => void handleSubmit(e)} className="space-y-4">
                    <div className="grid grid-cols-2 gap-2 rounded-md border bg-muted/40 p-1">
                        <button
                            type="button"
                            onClick={() => {
                                setMode('default');
                                setError(null);
                            }}
                            className={cn(
                                'rounded px-3 py-1.5 text-xs font-medium transition-colors',
                                mode === 'default'
                                    ? 'bg-background text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            App Database
                        </button>
                        <button
                            type="button"
                            onClick={() => {
                                setMode('custom');
                                setError(null);
                            }}
                            className={cn(
                                'rounded px-3 py-1.5 text-xs font-medium transition-colors',
                                mode === 'custom'
                                    ? 'bg-background text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            Custom Read-Only URL
                        </button>
                    </div>

                    {mode === 'default' ? (
                        <div className="rounded-md border bg-muted/25 p-3 text-xs">
                            <div className="flex items-center justify-between">
                                <span className="text-muted-foreground">
                                    Driver
                                </span>
                                <span className="font-mono font-semibold uppercase">
                                    {defaultConnection.driver}
                                </span>
                            </div>
                            <div className="mt-1.5 flex items-center justify-between">
                                <span className="text-muted-foreground">
                                    Database
                                </span>
                                <span className="font-mono font-semibold">
                                    {defaultConnection.database || 'configured'}
                                </span>
                            </div>
                        </div>
                    ) : (
                        <div className="space-y-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="dbml-driver">Driver</Label>
                                <div className="grid grid-cols-3 gap-2">
                                    {(['pgsql', 'mysql', 'sqlite'] as const).map(
                                        (opt) => (
                                            <button
                                                key={opt}
                                                type="button"
                                                onClick={() => setDriver(opt)}
                                                className={cn(
                                                    'rounded-md border px-2.5 py-1.5 text-xs font-medium uppercase transition-colors',
                                                    driver === opt
                                                        ? 'border-primary bg-primary/10 text-primary'
                                                        : 'bg-background text-muted-foreground hover:text-foreground',
                                                )}
                                            >
                                                {opt}
                                            </button>
                                        ),
                                    )}
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="dbml-connection-url">
                                    {driver === 'sqlite'
                                        ? 'SQLite File Path'
                                        : 'Read-Only Connection URL'}
                                </Label>
                                <Input
                                    id="dbml-connection-url"
                                    type={
                                        driver === 'sqlite'
                                            ? 'text'
                                            : 'password'
                                    }
                                    value={connectionUrl}
                                    onChange={(e) =>
                                        setConnectionUrl(e.target.value)
                                    }
                                    placeholder={urlPlaceholder}
                                    className="font-mono text-xs"
                                    autoComplete="off"
                                />
                                <p className="flex items-center gap-1 text-[11px] text-muted-foreground">
                                    <ShieldCheck className="size-3.5 text-emerald-500" />
                                    Credentials are never stored or echoed back.
                                </p>
                            </div>
                        </div>
                    )}

                    <div className="space-y-1.5">
                        <Label htmlFor="dbml-schema">
                            Schema filter (optional)
                        </Label>
                        <Input
                            id="dbml-schema"
                            value={schema}
                            onChange={(e) => setSchema(e.target.value)}
                            placeholder="public"
                            className="font-mono text-xs"
                        />
                    </div>

                    <div className="space-y-2 pt-1">
                        <label className="flex items-center gap-2 text-xs">
                            <Checkbox
                                checked={includeIndexes}
                                onCheckedChange={(checked) =>
                                    setIncludeIndexes(checked === true)
                                }
                            />
                            <span>Include secondary indexes</span>
                        </label>
                        <label className="flex items-center gap-2 text-xs">
                            <Checkbox
                                checked={includeSystemTables}
                                onCheckedChange={(checked) =>
                                    setIncludeSystemTables(checked === true)
                                }
                            />
                            <span>
                                Include Laravel system tables (migrations,
                                cache, jobs, sessions)
                            </span>
                        </label>
                    </div>

                    {error && (
                        <div className="rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-xs text-destructive">
                            {error}
                        </div>
                    )}

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={loading}>
                            {loading ? (
                                <>
                                    <Loader2 className="mr-1.5 size-3.5 animate-spin" />
                                    Introspecting...
                                </>
                            ) : (
                                'Generate DBML'
                            )}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
