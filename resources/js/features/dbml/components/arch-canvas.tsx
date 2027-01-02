import { Download, Maximize2, RotateCcw, ZoomIn, ZoomOut } from 'lucide-react';
import type { PointerEvent as ReactPointerEvent, WheelEvent } from 'react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { computeArchLayout } from '../services/dbml-layout';
import type { DbmlDocument, DbmlTable, NodePosition } from '../types/dbml';

interface ArchCanvasProps {
    document: DbmlDocument;
    onSvgReady?: (svg: SVGSVGElement | null) => void;
    fitTrigger?: number;
}

interface ViewState {
    x: number;
    y: number;
    scale: number;
}

function resolveNodeBadge(table: DbmlTable): { label: string; glyph: string } {
    const hint = (table.icon || table.nodeType || table.name).toLowerCase();

    if (
        hint.includes('db') ||
        hint.includes('postgres') ||
        hint.includes('mysql') ||
        hint.includes('sql') ||
        hint.includes('database')
    ) {
        return { label: 'DATABASE', glyph: 'DB' };
    }
    if (
        hint.includes('cache') ||
        hint.includes('redis') ||
        hint.includes('mem')
    ) {
        return { label: 'CACHE', glyph: '⚡' };
    }
    if (
        hint.includes('queue') ||
        hint.includes('worker') ||
        hint.includes('job') ||
        hint.includes('kafka')
    ) {
        return { label: 'WORKER', glyph: '⚙' };
    }
    if (
        hint.includes('storage') ||
        hint.includes('s3') ||
        hint.includes('bucket') ||
        hint.includes('media')
    ) {
        return { label: 'STORAGE', glyph: '⛁' };
    }
    if (
        hint.includes('gateway') ||
        hint.includes('proxy') ||
        hint.includes('nginx') ||
        hint.includes('cdn') ||
        hint.includes('edge')
    ) {
        return { label: 'GATEWAY', glyph: '⇄' };
    }
    if (
        hint.includes('mobile') ||
        hint.includes('ios') ||
        hint.includes('android')
    ) {
        return { label: 'MOBILE', glyph: '📱' };
    }
    if (
        hint.includes('web') ||
        hint.includes('spa') ||
        hint.includes('client') ||
        hint.includes('frontend')
    ) {
        return { label: 'CLIENT', glyph: '🌐' };
    }
    if (
        hint.includes('auth') ||
        hint.includes('identity') ||
        hint.includes('oauth')
    ) {
        return { label: 'AUTH', glyph: '🔒' };
    }
    if (
        hint.includes('api') ||
        hint.includes('laravel') ||
        hint.includes('backend') ||
        hint.includes('server')
    ) {
        return { label: 'API', glyph: 'API' };
    }

    return { label: 'SERVICE', glyph: '◆' };
}

export function ArchCanvas({
    document,
    onSvgReady,
    fitTrigger,
}: ArchCanvasProps) {
    const svgRef = useRef<SVGSVGElement>(null);
    const containerRef = useRef<HTMLDivElement>(null);

    const [view, setView] = useState<ViewState>({ x: 0, y: 0, scale: 0.92 });
    const [overrides, setOverrides] = useState<Record<string, NodePosition>>(
        {},
    );
    const [hoveredNode, setHoveredNode] = useState<string | null>(null);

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
        () => computeArchLayout(document, overrides),
        [document, overrides],
    );

    const nodeByName = useMemo(() => {
        const map = new Map<string, (typeof layout.nodes)[number]>();

        for (const node of layout.nodes) {
            map.set(node.table.name, node);
        }

        return map;
    }, [layout.nodes]);

    const connectedNodes = useMemo(() => {
        if (!hoveredNode) {
            return null;
        }

        const set = new Set<string>([hoveredNode]);

        for (const ref of document.refs) {
            if (ref.fromTable === hoveredNode) {
                set.add(ref.toTable);
            }
            if (ref.toTable === hoveredNode) {
                set.add(ref.fromTable);
            }
        }

        return set;
    }, [hoveredNode, document.refs]);

    const fitToView = useCallback(() => {
        const container = containerRef.current;

        if (!container || layout.nodes.length === 0) {
            return;
        }

        const rect = container.getBoundingClientRect();
        const scaleX = (rect.width - 48) / Math.max(layout.width, 1);
        const scaleY = (rect.height - 48) / Math.max(layout.height, 1);
        const scale = Math.max(0.25, Math.min(1.15, Math.min(scaleX, scaleY)));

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
    }, [fitTrigger, document.diagramType, document.direction]);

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
        link.download = `${document.title.toLowerCase().replace(/[^a-z0-9]+/g, '-') || 'architecture'}.svg`;
        link.click();
        URL.revokeObjectURL(url);
    };

    return (
        <div
            ref={containerRef}
            className="relative flex h-full min-h-0 flex-col overflow-hidden rounded-lg border bg-background"
            dir="ltr"
        >
            <div className="pointer-events-none absolute top-3 right-3 left-3 z-10 flex flex-wrap items-center justify-between gap-2">
                <div className="pointer-events-auto flex items-center gap-2 rounded-md border bg-card/95 px-2.5 py-1.5 shadow-sm backdrop-blur">
                    <span className="inline-flex items-center rounded bg-violet-500/15 px-1.5 py-0.5 text-[11px] font-semibold text-violet-700 dark:text-violet-300">
                        ARCH
                    </span>
                    <span className="max-w-48 truncate text-xs font-medium">
                        {document.title}
                    </span>
                    <span className="text-[11px] text-muted-foreground">
                        {document.tables.length} nodes · {document.refs.length}{' '}
                        edges · {document.direction}
                    </span>
                </div>

                <div className="pointer-events-auto flex items-center gap-1 rounded-md border bg-card/95 p-1 shadow-sm backdrop-blur">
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

            <svg
                ref={svgRef}
                onWheel={handleWheel}
                onPointerDown={handleBgPointerDown}
                onPointerMove={handlePointerMove}
                onPointerUp={handlePointerUp}
                onPointerCancel={handlePointerUp}
                className="h-full w-full cursor-grab touch-none bg-[radial-gradient(circle,hsl(var(--border))_1px,transparent_1px)] [background-size:22px_22px] active:cursor-grabbing"
            >
                <defs>
                    <marker
                        id="arch-arrow"
                        viewBox="0 0 10 10"
                        refX="9"
                        refY="5"
                        markerWidth="7"
                        markerHeight="7"
                        orient="auto-start-reverse"
                    >
                        <path d="M 0 1.5 L 9 5 L 0 8.5 z" fill="#64748b" />
                    </marker>
                </defs>

                <g
                    data-viewport="true"
                    transform={`translate(${view.x}, ${view.y}) scale(${view.scale})`}
                >
                    {/* Zones / boundaries */}
                    {layout.groups.map(({ group, x, y, width, height }) => {
                        const accent = group.color || '#7c3aed';

                        return (
                            <g key={group.name}>
                                <rect
                                    x={x}
                                    y={y}
                                    width={width}
                                    height={height}
                                    rx={14}
                                    fill={accent}
                                    fillOpacity={0.05}
                                    stroke={accent}
                                    strokeOpacity={0.5}
                                    strokeWidth={1.6}
                                    strokeDasharray="7 4"
                                />
                                <rect
                                    x={x + 12}
                                    y={y + 10}
                                    width={Math.max(
                                        76,
                                        group.name.length * 8 + 20,
                                    )}
                                    height={22}
                                    rx={6}
                                    fill={accent}
                                    fillOpacity={0.14}
                                />
                                <text
                                    x={x + 22}
                                    y={y + 25}
                                    fill={accent}
                                    fontSize={11}
                                    fontWeight={700}
                                    fontFamily="ui-sans-serif, system-ui, sans-serif"
                                >
                                    {group.name.toUpperCase()}
                                </text>
                            </g>
                        );
                    })}

                    {/* Directed connections */}
                    {document.refs.map((ref) => {
                        const fromNode = nodeByName.get(ref.fromTable);
                        const toNode = nodeByName.get(ref.toTable);

                        if (!fromNode || !toNode) {
                            return null;
                        }

                        const isHighlighted =
                            hoveredNode === null ||
                            ref.fromTable === hoveredNode ||
                            ref.toTable === hoveredNode;
                        const stroke = ref.color || '#64748b';

                        const isHorizontal = document.direction === 'LR';
                        let sx: number;
                        let sy: number;
                        let tx: number;
                        let ty: number;
                        let pathD: string;

                        if (isHorizontal) {
                            const forward =
                                fromNode.x + fromNode.width / 2 <=
                                toNode.x + toNode.width / 2;
                            sx = forward
                                ? fromNode.x + fromNode.width
                                : fromNode.x;
                            tx = forward ? toNode.x : toNode.x + toNode.width;
                            sy = fromNode.y + fromNode.height / 2;
                            ty = toNode.y + toNode.height / 2;
                            const bend = Math.max(40, Math.abs(tx - sx) * 0.42);
                            const c1x = forward ? sx + bend : sx - bend;
                            const c2x = forward ? tx - bend : tx + bend;
                            pathD = `M ${sx} ${sy} C ${c1x} ${sy}, ${c2x} ${ty}, ${tx} ${ty}`;
                        } else {
                            const downward =
                                fromNode.y + fromNode.height / 2 <=
                                toNode.y + toNode.height / 2;
                            sx = fromNode.x + fromNode.width / 2;
                            tx = toNode.x + toNode.width / 2;
                            sy = downward
                                ? fromNode.y + fromNode.height
                                : fromNode.y;
                            ty = downward ? toNode.y : toNode.y + toNode.height;
                            const bend = Math.max(36, Math.abs(ty - sy) * 0.42);
                            const c1y = downward ? sy + bend : sy - bend;
                            const c2y = downward ? ty - bend : ty + bend;
                            pathD = `M ${sx} ${sy} C ${sx} ${c1y}, ${tx} ${c2y}, ${tx} ${ty}`;
                        }

                        const midX = (sx + tx) / 2;
                        const midY = (sy + ty) / 2;
                        const label = ref.label || ref.protocol || ref.name;

                        return (
                            <g key={ref.id} opacity={isHighlighted ? 1 : 0.16}>
                                <path
                                    d={pathD}
                                    fill="none"
                                    stroke={stroke}
                                    strokeWidth={
                                        hoveredNode && isHighlighted ? 2.4 : 1.7
                                    }
                                    markerEnd="url(#arch-arrow)"
                                    markerStart={
                                        ref.cardinality.includes('<>')
                                            ? 'url(#arch-arrow)'
                                            : undefined
                                    }
                                />
                                {label && (
                                    <g
                                        transform={`translate(${midX}, ${midY})`}
                                    >
                                        <rect
                                            x={-(label.length * 3.4 + 10)}
                                            y={-10}
                                            width={label.length * 6.8 + 20}
                                            height={20}
                                            rx={10}
                                            fill="#ffffff"
                                            stroke={stroke}
                                            strokeWidth={1}
                                        />
                                        <text
                                            textAnchor="middle"
                                            y={3.5}
                                            fontSize={10}
                                            fontWeight={600}
                                            fill="#0f172a"
                                            fontFamily="ui-sans-serif, system-ui, sans-serif"
                                        >
                                            {label}
                                        </text>
                                    </g>
                                )}
                            </g>
                        );
                    })}

                    {/* Service nodes */}
                    {layout.nodes.map((node) => {
                        const { table, x, y, width, height } = node;
                        const accent = table.color || '#7c3aed';
                        const badge = resolveNodeBadge(table);
                        const isDimmed =
                            connectedNodes !== null &&
                            !connectedNodes.has(table.name);
                        const subtitle = table.note
                            ? table.note.split('\n')[0]
                            : badge.label;

                        return (
                            <g
                                key={table.id}
                                transform={`translate(${x}, ${y})`}
                                opacity={isDimmed ? 0.25 : 1}
                                className="cursor-move"
                                onMouseEnter={() => setHoveredNode(table.name)}
                                onMouseLeave={() => setHoveredNode(null)}
                                onPointerDown={(e) =>
                                    handleNodePointerDown(e, table.name, x, y)
                                }
                            >
                                <rect
                                    width={width}
                                    height={height}
                                    rx={12}
                                    fill="#ffffff"
                                    stroke={
                                        hoveredNode === table.name
                                            ? accent
                                            : '#cbd5e1'
                                    }
                                    strokeWidth={
                                        hoveredNode === table.name ? 2.2 : 1.4
                                    }
                                />
                                <rect
                                    x={0}
                                    y={0}
                                    width={6}
                                    height={height}
                                    rx={3}
                                    fill={accent}
                                />
                                <rect
                                    x={16}
                                    y={14}
                                    width={32}
                                    height={32}
                                    rx={8}
                                    fill={accent}
                                    fillOpacity={0.14}
                                />
                                <text
                                    x={32}
                                    y={35}
                                    textAnchor="middle"
                                    fontSize={badge.glyph.length > 2 ? 10 : 14}
                                    fontWeight={800}
                                    fill={accent}
                                    fontFamily="ui-sans-serif, system-ui, sans-serif"
                                >
                                    {badge.glyph}
                                </text>
                                <text
                                    x={58}
                                    y={28}
                                    fontSize={13}
                                    fontWeight={700}
                                    fill="#0f172a"
                                    fontFamily="ui-monospace, SFMono-Regular, Menlo, monospace"
                                >
                                    {table.name}
                                </text>
                                <text
                                    x={58}
                                    y={44}
                                    fontSize={10}
                                    fill="#64748b"
                                    fontFamily="ui-sans-serif, system-ui, sans-serif"
                                >
                                    {subtitle.length > 24
                                        ? `${subtitle.slice(0, 23)}…`
                                        : subtitle}
                                </text>
                                <line
                                    x1={16}
                                    y1={60}
                                    x2={width - 14}
                                    y2={60}
                                    stroke="#e2e8f0"
                                    strokeWidth={1}
                                />
                                {table.columns.slice(0, 4).map((col, idx) => (
                                    <g
                                        key={`${table.name}.${col.name}`}
                                        transform={`translate(16, ${76 + idx * 20})`}
                                    >
                                        <text
                                            fontSize={10.5}
                                            fill="#475569"
                                            fontFamily="ui-monospace, SFMono-Regular, Menlo, monospace"
                                        >
                                            {col.name}
                                        </text>
                                        <text
                                            x={width - 30}
                                            textAnchor="end"
                                            fontSize={10}
                                            fontWeight={600}
                                            fill={accent}
                                            fontFamily="ui-monospace, SFMono-Regular, Menlo, monospace"
                                        >
                                            {col.type}
                                        </text>
                                    </g>
                                ))}
                            </g>
                        );
                    })}
                </g>
            </svg>
        </div>
    );
}
