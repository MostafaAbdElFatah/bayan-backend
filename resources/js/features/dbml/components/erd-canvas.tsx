import {
    Download,
    Maximize2,
    RotateCcw,
    Search,
    ZoomIn,
    ZoomOut,
} from 'lucide-react';
import type { PointerEvent as ReactPointerEvent, WheelEvent } from 'react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
    computeErdLayout,
    ERD_HEADER_HEIGHT,
    ERD_ROW_HEIGHT,
} from '../services/dbml-layout';
import type { DbmlDocument, DbmlRef, NodePosition } from '../types/dbml';

interface ErdCanvasProps {
    document: DbmlDocument;
    onSvgReady?: (svg: SVGSVGElement | null) => void;
    fitTrigger?: number;
}

interface ViewState {
    x: number;
    y: number;
    scale: number;
}

function getCardinalityLabels(cardinality: DbmlRef['cardinality']): {
    from: string;
    to: string;
} {
    switch (cardinality) {
        case '>':
            return { from: '*', to: '1' };
        case '>?':
            return { from: '*', to: '0..1' };
        case '?>':
            return { from: '0..*', to: '1' };
        case '?>?':
            return { from: '0..*', to: '0..1' };
        case '<':
            return { from: '1', to: '*' };
        case '<?':
            return { from: '1', to: '0..*' };
        case '?<':
            return { from: '0..1', to: '*' };
        case '?<?':
            return { from: '0..1', to: '0..*' };
        case '-':
            return { from: '1', to: '1' };
        case '-?':
            return { from: '1', to: '0..1' };
        case '?-':
            return { from: '0..1', to: '1' };
        case '?-?':
            return { from: '0..1', to: '0..1' };
        case '<>':
        case '<>?':
        case '?<>':
        case '?<>?':
            return { from: '*', to: '*' };
    }
}

export function ErdCanvas({
    document,
    onSvgReady,
    fitTrigger,
}: ErdCanvasProps) {
    const svgRef = useRef<SVGSVGElement>(null);
    const containerRef = useRef<HTMLDivElement>(null);

    const [view, setView] = useState<ViewState>({ x: 0, y: 0, scale: 0.92 });
    const [overrides, setOverrides] = useState<Record<string, NodePosition>>(
        {},
    );
    const [hoveredTable, setHoveredTable] = useState<string | null>(null);
    const [searchQuery, setSearchQuery] = useState('');

    const dragRef = useRef<
        | {
              kind: 'pan';
              startX: number;
              startY: number;
              origX: number;
              origY: number;
          }
        | {
              kind: 'node';
              tableName: string;
              startX: number;
              startY: number;
              origX: number;
              origY: number;
          }
        | null
    >(null);

    const layout = useMemo(
        () => computeErdLayout(document, overrides),
        [document, overrides],
    );

    const nodeByName = useMemo(() => {
        const map = new Map<string, (typeof layout.nodes)[number]>();

        for (const node of layout.nodes) {
            map.set(node.table.name, node);
        }

        return map;
    }, [layout.nodes]);

    const fkColumns = useMemo(() => {
        const set = new Set<string>();

        for (const ref of document.refs) {
            set.add(`${ref.fromTable}.${ref.fromColumn}`);
        }

        return set;
    }, [document.refs]);

    const connectedTables = useMemo(() => {
        if (!hoveredTable) {
            return null;
        }

        const set = new Set<string>([hoveredTable]);

        for (const ref of document.refs) {
            if (ref.fromTable === hoveredTable) {
                set.add(ref.toTable);
            }
            if (ref.toTable === hoveredTable) {
                set.add(ref.fromTable);
            }
        }

        return set;
    }, [hoveredTable, document.refs]);

    const fitToView = useCallback(() => {
        const container = containerRef.current;

        if (!container || layout.nodes.length === 0) {
            return;
        }

        const rect = container.getBoundingClientRect();
        const scaleX = (rect.width - 48) / Math.max(layout.width, 1);
        const scaleY = (rect.height - 48) / Math.max(layout.height, 1);
        const scale = Math.max(0.2, Math.min(1.15, Math.min(scaleX, scaleY)));

        setView({
            x: (rect.width - layout.width * scale) / 2,
            y: (rect.height - layout.height * scale) / 2,
            scale,
        });
    }, [layout.height, layout.nodes.length, layout.width]);

    useEffect(() => {
        onSvgReady?.(svgRef.current);
    }, [onSvgReady]);

    useEffect(() => {
        fitToView();
    }, [fitTrigger, document.diagramType]);

    const handleWheel = (event: WheelEvent<SVGSVGElement>) => {
        event.preventDefault();
        const factor = event.deltaY < 0 ? 1.08 : 0.92;
        const container = containerRef.current;

        if (!container) {
            return;
        }

        const rect = container.getBoundingClientRect();
        const mx = event.clientX - rect.left;
        const my = event.clientY - rect.top;

        setView((prev) => {
            const nextScale = Math.max(0.2, Math.min(2.5, prev.scale * factor));
            const ratio = nextScale / prev.scale;

            return {
                scale: nextScale,
                x: mx - (mx - prev.x) * ratio,
                y: my - (my - prev.y) * ratio,
            };
        });
    };

    const handleBgPointerDown = (event: ReactPointerEvent<SVGSVGElement>) => {
        if (event.button !== 0) {
            return;
        }
        event.currentTarget.setPointerCapture(event.pointerId);
        dragRef.current = {
            kind: 'pan',
            startX: event.clientX,
            startY: event.clientY,
            origX: view.x,
            origY: view.y,
        };
    };

    const handleNodePointerDown = (
        event: ReactPointerEvent<SVGGElement>,
        tableName: string,
        origX: number,
        origY: number,
    ) => {
        event.stopPropagation();
        svgRef.current?.setPointerCapture(event.pointerId);
        dragRef.current = {
            kind: 'node',
            tableName,
            startX: event.clientX,
            startY: event.clientY,
            origX,
            origY,
        };
    };

    const handlePointerMove = (event: ReactPointerEvent<SVGSVGElement>) => {
        const drag = dragRef.current;

        if (!drag) {
            return;
        }

        const dx = event.clientX - drag.startX;
        const dy = event.clientY - drag.startY;

        if (drag.kind === 'pan') {
            setView((prev) => ({
                ...prev,
                x: drag.origX + dx,
                y: drag.origY + dy,
            }));
        } else {
            setOverrides((prev) => ({
                ...prev,
                [drag.tableName]: {
                    x: Math.round(drag.origX + dx / view.scale),
                    y: Math.round(drag.origY + dy / view.scale),
                },
            }));
        }
    };

    const handlePointerUp = () => {
        dragRef.current = null;
    };

    const handleExportSvg = () => {
        const svg = svgRef.current;

        if (!svg) {
            return;
        }

        const clone = svg.cloneNode(true) as SVGSVGElement;
        clone.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        clone.setAttribute('viewBox', `0 0 ${layout.width} ${layout.height}`);
        clone.setAttribute('width', String(layout.width));
        clone.setAttribute('height', String(layout.height));

        const rootGroup = clone.querySelector('g[data-viewport]');
        rootGroup?.setAttribute('transform', 'translate(0, 0) scale(1)');

        const serializer = new XMLSerializer();
        const source = serializer.serializeToString(clone);
        const blob = new Blob([source], {
            type: 'image/svg+xml;charset=utf-8',
        });
        const url = URL.createObjectURL(blob);
        const link = window.document.createElement('a');
        link.href = url;
        link.download = `${document.title.toLowerCase().replace(/[^a-z0-9]+/g, '-') || 'erd'}.svg`;
        link.click();
        URL.revokeObjectURL(url);
    };

    const normalizedSearch = searchQuery.trim().toLowerCase();

    return (
        <div
            ref={containerRef}
            className="relative flex h-full min-h-0 flex-col overflow-hidden rounded-lg border bg-background"
            dir="ltr"
        >
            {/* Floating top bar */}
            <div className="pointer-events-none absolute top-3 right-3 left-3 z-10 flex flex-wrap items-center justify-between gap-2">
                <div className="pointer-events-auto flex items-center gap-2 rounded-md border bg-card/95 px-2.5 py-1.5 shadow-sm backdrop-blur">
                    <span className="inline-flex items-center rounded bg-teal-500/15 px-1.5 py-0.5 text-[11px] font-semibold text-teal-700 dark:text-teal-300">
                        ERD
                    </span>
                    <span className="max-w-44 truncate text-xs font-medium">
                        {document.title}
                    </span>
                    <span className="text-[11px] text-muted-foreground">
                        {document.tables.length}T · {document.refs.length}R
                    </span>
                </div>

                <div className="pointer-events-auto flex items-center gap-1.5 rounded-md border bg-card/95 p-1 shadow-sm backdrop-blur">
                    <div className="relative">
                        <Search className="pointer-events-none absolute top-1.5 left-2 size-3.5 text-muted-foreground" />
                        <input
                            type="text"
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder="Filter tables..."
                            className="h-6 w-32 rounded border bg-background pr-2 pl-6 text-xs outline-none focus:border-primary"
                        />
                    </div>
                    <button
                        type="button"
                        onClick={() =>
                            setView((p) => ({
                                ...p,
                                scale: Math.max(0.2, p.scale * 0.85),
                            }))
                        }
                        title="Zoom out"
                        className="rounded p-1 hover:bg-accent"
                    >
                        <ZoomOut className="size-3.5" />
                    </button>
                    <span className="w-10 text-center text-[11px] font-medium text-muted-foreground tabular-nums">
                        {Math.round(view.scale * 100)}%
                    </span>
                    <button
                        type="button"
                        onClick={() =>
                            setView((p) => ({
                                ...p,
                                scale: Math.min(2.5, p.scale * 1.15),
                            }))
                        }
                        title="Zoom in"
                        className="rounded p-1 hover:bg-accent"
                    >
                        <ZoomIn className="size-3.5" />
                    </button>
                    <button
                        type="button"
                        onClick={fitToView}
                        title="Fit to view"
                        className="rounded p-1 hover:bg-accent"
                    >
                        <Maximize2 className="size-3.5" />
                    </button>
                    <button
                        type="button"
                        onClick={() => {
                            setOverrides({});
                            requestAnimationFrame(fitToView);
                        }}
                        title="Reset layout"
                        className="rounded p-1 hover:bg-accent"
                    >
                        <RotateCcw className="size-3.5" />
                    </button>
                    <button
                        type="button"
                        onClick={handleExportSvg}
                        title="Export SVG"
                        className="rounded p-1 hover:bg-accent"
                    >
                        <Download className="size-3.5" />
                    </button>
                </div>
            </div>

            {layout.nodes.length === 0 ? (
                <div className="flex flex-1 items-center justify-center p-8 text-center text-sm text-muted-foreground">
                    Write <code className="mx-1 font-mono">Table</code>{' '}
                    definitions in the editor or generate DBML from a database
                    connection to render an ERD.
                </div>
            ) : (
                <svg
                    ref={svgRef}
                    onWheel={handleWheel}
                    onPointerDown={handleBgPointerDown}
                    onPointerMove={handlePointerMove}
                    onPointerUp={handlePointerUp}
                    onPointerCancel={handlePointerUp}
                    className="h-full w-full cursor-grab touch-none bg-[radial-gradient(circle,hsl(var(--border))_1px,transparent_1px)] [background-size:20px_20px] active:cursor-grabbing"
                >
                    <g
                        data-viewport="true"
                        transform={`translate(${view.x}, ${view.y}) scale(${view.scale})`}
                    >
                        {/* Table groups */}
                        {layout.groups.map(({ group, x, y, width, height }) => {
                            const accent = group.color || '#64748b';

                            return (
                                <g key={group.name}>
                                    <rect
                                        x={x}
                                        y={y}
                                        width={width}
                                        height={height}
                                        rx={12}
                                        fill={accent}
                                        fillOpacity={0.055}
                                        stroke={accent}
                                        strokeOpacity={0.45}
                                        strokeWidth={1.5}
                                        strokeDasharray="6 4"
                                    />
                                    <text
                                        x={x + 14}
                                        y={y + 24}
                                        fill={accent}
                                        fontSize={12}
                                        fontWeight={700}
                                        fontFamily="ui-sans-serif, system-ui, sans-serif"
                                    >
                                        {group.name}
                                    </text>
                                </g>
                            );
                        })}

                        {/* Relationships */}
                        {document.refs.map((ref) => {
                            const fromNode = nodeByName.get(ref.fromTable);
                            const toNode = nodeByName.get(ref.toTable);

                            if (!fromNode || !toNode) {
                                return null;
                            }

                            const isHighlighted =
                                hoveredTable === null ||
                                ref.fromTable === hoveredTable ||
                                ref.toTable === hoveredTable;
                            const stroke =
                                ref.color ||
                                (hoveredTable && isHighlighted
                                    ? '#0d9488'
                                    : '#64748b');

                            const fromColIdx = Math.max(
                                0,
                                fromNode.table.columns.findIndex(
                                    (c) => c.name === ref.fromColumn,
                                ),
                            );
                            const toColIdx = Math.max(
                                0,
                                toNode.table.columns.findIndex(
                                    (c) => c.name === ref.toColumn,
                                ),
                            );

                            const fromY =
                                fromNode.y +
                                ERD_HEADER_HEIGHT +
                                fromColIdx * ERD_ROW_HEIGHT +
                                ERD_ROW_HEIGHT / 2;
                            const toY =
                                toNode.y +
                                ERD_HEADER_HEIGHT +
                                toColIdx * ERD_ROW_HEIGHT +
                                ERD_ROW_HEIGHT / 2;

                            let pathD: string;
                            let fromLabelX: number;
                            let toLabelX: number;

                            if (fromNode.table.name === toNode.table.name) {
                                const sx = fromNode.x + fromNode.width;
                                pathD = `M ${sx} ${fromY} C ${sx + 68} ${fromY}, ${sx + 68} ${toY}, ${sx} ${toY}`;
                                fromLabelX = sx + 14;
                                toLabelX = sx + 14;
                            } else {
                                const fromCenterX =
                                    fromNode.x + fromNode.width / 2;
                                const toCenterX = toNode.x + toNode.width / 2;
                                const fromRight = fromCenterX <= toCenterX;
                                const sx = fromRight
                                    ? fromNode.x + fromNode.width
                                    : fromNode.x;
                                const tx = fromRight
                                    ? toNode.x
                                    : toNode.x + toNode.width;
                                const bend = Math.max(
                                    48,
                                    Math.abs(tx - sx) * 0.45,
                                );
                                const c1x = fromRight ? sx + bend : sx - bend;
                                const c2x = fromRight ? tx - bend : tx + bend;

                                pathD = `M ${sx} ${fromY} C ${c1x} ${fromY}, ${c2x} ${toY}, ${tx} ${toY}`;
                                fromLabelX = fromRight ? sx + 12 : sx - 12;
                                toLabelX = fromRight ? tx - 12 : tx + 12;
                            }

                            const labels = getCardinalityLabels(
                                ref.cardinality,
                            );

                            return (
                                <g
                                    key={ref.id}
                                    opacity={isHighlighted ? 1 : 0.18}
                                >
                                    <path
                                        d={pathD}
                                        fill="none"
                                        stroke={stroke}
                                        strokeWidth={
                                            hoveredTable && isHighlighted
                                                ? 2.2
                                                : 1.5
                                        }
                                    />
                                    <text
                                        x={fromLabelX}
                                        y={fromY - 6}
                                        textAnchor="middle"
                                        fontSize={10}
                                        fontWeight={700}
                                        fill={stroke}
                                    >
                                        {labels.from}
                                    </text>
                                    <text
                                        x={toLabelX}
                                        y={toY - 6}
                                        textAnchor="middle"
                                        fontSize={10}
                                        fontWeight={700}
                                        fill={stroke}
                                    >
                                        {labels.to}
                                    </text>
                                </g>
                            );
                        })}

                        {/* Table cards */}
                        {layout.nodes.map((node) => {
                            const { table, x, y, width, height } = node;
                            const headerBg = table.headerColor || '#0d9488';
                            const matchesSearch =
                                normalizedSearch === '' ||
                                table.name
                                    .toLowerCase()
                                    .includes(normalizedSearch) ||
                                table.columns.some((col) =>
                                    col.name
                                        .toLowerCase()
                                        .includes(normalizedSearch),
                                );
                            const isDimmed =
                                !matchesSearch ||
                                (connectedTables !== null &&
                                    !connectedTables.has(table.name));

                            return (
                                <g
                                    key={table.id}
                                    transform={`translate(${x}, ${y})`}
                                    opacity={isDimmed ? 0.25 : 1}
                                    className="cursor-move"
                                    onMouseEnter={() =>
                                        setHoveredTable(table.name)
                                    }
                                    onMouseLeave={() => setHoveredTable(null)}
                                    onPointerDown={(e) =>
                                        handleNodePointerDown(
                                            e,
                                            table.name,
                                            x,
                                            y,
                                        )
                                    }
                                >
                                    <rect
                                        width={width}
                                        height={height}
                                        rx={8}
                                        fill="#ffffff"
                                        stroke={
                                            hoveredTable === table.name
                                                ? headerBg
                                                : '#cbd5e1'
                                        }
                                        strokeWidth={
                                            hoveredTable === table.name
                                                ? 2
                                                : 1.2
                                        }
                                    />
                                    <path
                                        d={`M 0 8 Q 0 0 8 0 L ${width - 8} 0 Q ${width} 0 ${width} 8 L ${width} ${ERD_HEADER_HEIGHT} L 0 ${ERD_HEADER_HEIGHT} Z`}
                                        fill={headerBg}
                                    />
                                    <text
                                        x={12}
                                        y={24}
                                        fill="#ffffff"
                                        fontSize={13}
                                        fontWeight={700}
                                        fontFamily="ui-monospace, SFMono-Regular, Menlo, monospace"
                                    >
                                        {table.name}
                                    </text>
                                    {table.alias && (
                                        <text
                                            x={width - 10}
                                            y={23}
                                            textAnchor="end"
                                            fill="#ffffff"
                                            fillOpacity={0.8}
                                            fontSize={10}
                                            fontFamily="ui-monospace, SFMono-Regular, Menlo, monospace"
                                        >
                                            as {table.alias}
                                        </text>
                                    )}

                                    {table.columns.map((col, idx) => {
                                        const rowY =
                                            ERD_HEADER_HEIGHT +
                                            idx * ERD_ROW_HEIGHT;
                                        const isFk = fkColumns.has(
                                            `${table.name}.${col.name}`,
                                        );

                                        return (
                                            <g
                                                key={`${table.name}.${col.name}`}
                                            >
                                                {idx % 2 === 1 && (
                                                    <rect
                                                        x={1}
                                                        y={rowY}
                                                        width={width - 2}
                                                        height={ERD_ROW_HEIGHT}
                                                        fill="#f8fafc"
                                                    />
                                                )}
                                                <text
                                                    x={10}
                                                    y={rowY + 17}
                                                    fontSize={11}
                                                    fontWeight={
                                                        col.pk ? 700 : 500
                                                    }
                                                    fill={
                                                        col.pk
                                                            ? '#0f172a'
                                                            : '#1e293b'
                                                    }
                                                    fontFamily="ui-monospace, SFMono-Regular, Menlo, monospace"
                                                >
                                                    {col.pk
                                                        ? '🔑 '
                                                        : isFk
                                                          ? '🔗 '
                                                          : ''}
                                                    {col.name.length > 20
                                                        ? `${col.name.slice(0, 19)}…`
                                                        : col.name}
                                                </text>
                                                <text
                                                    x={width - 10}
                                                    y={rowY + 17}
                                                    textAnchor="end"
                                                    fontSize={10}
                                                    fill="#64748b"
                                                    fontFamily="ui-monospace, SFMono-Regular, Menlo, monospace"
                                                >
                                                    {col.type.length > 15
                                                        ? `${col.type.slice(0, 14)}…`
                                                        : col.type}
                                                    {col.unique ? ' UQ' : ''}
                                                    {col.notNull && !col.pk
                                                        ? ' *'
                                                        : ''}
                                                </text>
                                            </g>
                                        );
                                    })}
                                </g>
                            );
                        })}
                    </g>
                </svg>
            )}
        </div>
    );
}
