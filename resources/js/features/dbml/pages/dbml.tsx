import { Head } from '@inertiajs/react';
import {
    Code2,
    Columns2,
    Database,
    Download,
    GitBranch,
    Network,
    Upload,
} from 'lucide-react';
import type { ChangeEvent } from 'react';
import { useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import {
    generate as generateDbmlRoute,
    index as dbmlIndex,
} from '@/routes/dbml';
import { Button } from '@/shared/components/ui/button/button';
import { cn } from '@/shared/lib/utils';
import { ArchCanvas } from '../components/arch-canvas';
import { DbConnectDialog } from '../components/db-connect-dialog';
import { DbmlEditor } from '../components/dbml-editor';
import { ErdCanvas } from '../components/erd-canvas';
import { parseDbml } from '../services/dbml-parser';
import { ARCH_SAMPLE_DBML, ERD_SAMPLE_DBML } from '../services/dbml-samples';
import type {
    DefaultConnectionInfo,
    GenerateDbmlResponse,
} from '../types/dbml';

interface DbmlStudioPageProps {
    defaultConnection: DefaultConnectionInfo;
}

type ViewMode = 'split' | 'editor' | 'diagram';

export default function DbmlStudioPage({
    defaultConnection,
}: DbmlStudioPageProps) {
    const [source, setSource] = useState<string>(ERD_SAMPLE_DBML);
    const [viewMode, setViewMode] = useState<ViewMode>('split');
    const [connectOpen, setConnectOpen] = useState(false);
    const [fitTrigger, setFitTrigger] = useState(0);
    const fileInputRef = useRef<HTMLInputElement>(null);

    const parsed = useMemo(() => parseDbml(source), [source]);

    const handleUpload = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0];

        if (!file) {
            return;
        }

        const reader = new FileReader();
        reader.onload = () => {
            if (typeof reader.result === 'string') {
                setSource(reader.result);
                setFitTrigger((n) => n + 1);
                toast.success(`Loaded ${file.name}`);
            }
        };
        reader.readAsText(file);
        event.target.value = '';
    };

    const handleDownload = () => {
        const blob = new Blob([source], {
            type: 'text/plain;charset=utf-8',
        });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `${parsed.title.toLowerCase().replace(/[^a-z0-9]+/g, '-') || 'schema'}.dbml`;
        link.click();
        URL.revokeObjectURL(url);
    };

    const handleGenerated = (result: GenerateDbmlResponse) => {
        setSource(result.dbml);
        setFitTrigger((n) => n + 1);
        toast.success(
            `Generated DBML: ${result.stats.tables} tables, ${result.stats.references} refs (${result.stats.driver}).`,
        );
    };

    return (
        <>
            <Head title="DBML Studio" />
            <div className="flex h-[calc(100vh-4.5rem)] min-h-[560px] flex-col gap-3 p-4">
                {/* Studio toolbar */}
                <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-card px-3 py-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <h1 className="text-sm font-semibold tracking-tight">
                            DBML Studio
                        </h1>
                        <span
                            className={cn(
                                'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold',
                                parsed.diagramType === 'arch'
                                    ? 'bg-violet-500/15 text-violet-700 dark:text-violet-300'
                                    : 'bg-teal-500/15 text-teal-700 dark:text-teal-300',
                            )}
                        >
                            {parsed.diagramType === 'arch' ? (
                                <>
                                    <Network className="size-3" />
                                    Architecture (diagram_type: arch)
                                </>
                            ) : (
                                <>
                                    <GitBranch className="size-3" />
                                    ERD
                                </>
                            )}
                        </span>

                        <div className="mx-1 hidden h-4 w-px bg-border sm:block" />

                        <div className="flex items-center gap-1">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="h-7 px-2 text-xs"
                                onClick={() => {
                                    setSource(ERD_SAMPLE_DBML);
                                    setFitTrigger((n) => n + 1);
                                }}
                            >
                                ERD Sample
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="h-7 px-2 text-xs"
                                onClick={() => {
                                    setSource(ARCH_SAMPLE_DBML);
                                    setFitTrigger((n) => n + 1);
                                }}
                            >
                                Arch Sample
                            </Button>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-1.5">
                        <input
                            ref={fileInputRef}
                            type="file"
                            accept=".dbml,.txt"
                            className="hidden"
                            onChange={handleUpload}
                        />
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="h-7 gap-1 px-2.5 text-xs"
                            onClick={() => fileInputRef.current?.click()}
                        >
                            <Upload className="size-3.5" />
                            Open .dbml
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="h-7 gap-1 px-2.5 text-xs"
                            onClick={handleDownload}
                        >
                            <Download className="size-3.5" />
                            Save .dbml
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            className="h-7 gap-1.5 px-2.5 text-xs"
                            onClick={() => setConnectOpen(true)}
                        >
                            <Database className="size-3.5" />
                            Generate from DB
                        </Button>

                        <div className="ml-1 flex items-center rounded-md border bg-muted/40 p-0.5">
                            <button
                                type="button"
                                title="Editor only"
                                onClick={() => setViewMode('editor')}
                                className={cn(
                                    'rounded p-1 transition-colors',
                                    viewMode === 'editor'
                                        ? 'bg-background text-foreground shadow-sm'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <Code2 className="size-3.5" />
                            </button>
                            <button
                                type="button"
                                title="Split view"
                                onClick={() => setViewMode('split')}
                                className={cn(
                                    'rounded p-1 transition-colors',
                                    viewMode === 'split'
                                        ? 'bg-background text-foreground shadow-sm'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <Columns2 className="size-3.5" />
                            </button>
                            <button
                                type="button"
                                title="Diagram only"
                                onClick={() => {
                                    setViewMode('diagram');
                                    setFitTrigger((n) => n + 1);
                                }}
                                className={cn(
                                    'rounded p-1 transition-colors',
                                    viewMode === 'diagram'
                                        ? 'bg-background text-foreground shadow-sm'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <GitBranch className="size-3.5" />
                            </button>
                        </div>
                    </div>
                </div>

                {/* Split workspace */}
                <div
                    className={cn(
                        'grid min-h-0 flex-1 gap-3',
                        viewMode === 'split'
                            ? 'grid-cols-1 lg:grid-cols-12'
                            : 'grid-cols-1',
                    )}
                >
                    {viewMode !== 'diagram' && (
                        <div
                            className={cn(
                                'min-h-[300px] min-w-0',
                                viewMode === 'split' && 'lg:col-span-5',
                            )}
                        >
                            <DbmlEditor
                                value={source}
                                onChange={setSource}
                                diagnostics={parsed.diagnostics}
                            />
                        </div>
                    )}

                    {viewMode !== 'editor' && (
                        <div
                            className={cn(
                                'min-h-[360px] min-w-0',
                                viewMode === 'split' && 'lg:col-span-7',
                            )}
                        >
                            {parsed.diagramType === 'arch' ? (
                                <ArchCanvas
                                    document={parsed}
                                    fitTrigger={fitTrigger}
                                />
                            ) : (
                                <ErdCanvas
                                    document={parsed}
                                    fitTrigger={fitTrigger}
                                />
                            )}
                        </div>
                    )}
                </div>
            </div>

            <DbConnectDialog
                open={connectOpen}
                onOpenChange={setConnectOpen}
                defaultConnection={defaultConnection}
                generateUrl={generateDbmlRoute.url()}
                onGenerated={handleGenerated}
            />
        </>
    );
}

DbmlStudioPage.layout = {
    breadcrumbs: [
        {
            title: 'DBML Studio',
            href: dbmlIndex(),
        },
    ],
};
