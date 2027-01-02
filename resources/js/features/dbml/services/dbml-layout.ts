import type {
    DbmlDocument,
    DbmlTable,
    DiagramLayout,
    LaidOutGroup,
    LaidOutNode,
    NodePosition,
} from '../types/dbml';

export const ERD_TABLE_WIDTH = 272;
export const ERD_HEADER_HEIGHT = 38;
export const ERD_ROW_HEIGHT = 27;
export const ERD_FOOTER_PADDING = 8;

export const ARCH_NODE_WIDTH = 216;
export const ARCH_NODE_BASE_HEIGHT = 78;
export const ARCH_NODE_ROW_HEIGHT = 20;

export function getErdTableHeight(table: DbmlTable): number {
    const rowCount = Math.max(1, table.columns.length);

    return ERD_HEADER_HEIGHT + rowCount * ERD_ROW_HEIGHT + ERD_FOOTER_PADDING;
}

export function getArchNodeHeight(table: DbmlTable): number {
    const visibleProps = Math.min(4, table.columns.length);

    return ARCH_NODE_BASE_HEIGHT + visibleProps * ARCH_NODE_ROW_HEIGHT;
}

export function computeErdLayout(
    doc: DbmlDocument,
    overrides: Record<string, NodePosition>,
): DiagramLayout {
    const nodes: LaidOutNode[] = [];
    const groups: LaidOutGroup[] = [];
    const assigned = new Set<string>();

    const tableMap = new Map<string, DbmlTable>();

    for (const table of doc.tables) {
        tableMap.set(table.name, table);
    }

    const colGap = 72;
    const rowGap = 56;
    const groupPadX = 28;
    const groupPadTop = 44;
    const groupPadBottom = 26;
    let cursorX = 48;
    const startY = 48;
    let maxHeight = 400;

    for (const group of doc.groups) {
        const groupTables = group.tables
            .map((name) => tableMap.get(name))
            .filter((table): table is DbmlTable => table !== undefined);

        if (groupTables.length === 0) {
            continue;
        }

        const cols = Math.min(
            2,
            Math.max(1, Math.ceil(Math.sqrt(groupTables.length))),
        );
        let localMaxW = 0;
        let localY = startY + groupPadTop;
        const groupNodes: LaidOutNode[] = [];

        for (let idx = 0; idx < groupTables.length; idx += cols) {
            const rowTables = groupTables.slice(idx, idx + cols);
            let rowMaxH = 0;
            let localX = cursorX + groupPadX;

            for (const table of rowTables) {
                assigned.add(table.name);
                const height = getErdTableHeight(table);
                const override = overrides[table.name];
                const node: LaidOutNode = {
                    table,
                    x: override?.x ?? localX,
                    y: override?.y ?? localY,
                    width: ERD_TABLE_WIDTH,
                    height,
                    groupName: group.name,
                };
                nodes.push(node);
                groupNodes.push(node);

                localX += ERD_TABLE_WIDTH + colGap;
                rowMaxH = Math.max(rowMaxH, height);
            }

            localMaxW = Math.max(
                localMaxW,
                rowTables.length * ERD_TABLE_WIDTH +
                    (rowTables.length - 1) * colGap,
            );
            localY += rowMaxH + rowGap;
        }

        const minX = Math.min(...groupNodes.map((n) => n.x)) - groupPadX;
        const minY = Math.min(...groupNodes.map((n) => n.y)) - groupPadTop;
        const maxX =
            Math.max(...groupNodes.map((n) => n.x + n.width)) + groupPadX;
        const maxY =
            Math.max(...groupNodes.map((n) => n.y + n.height)) + groupPadBottom;

        groups.push({
            group,
            x: minX,
            y: minY,
            width: maxX - minX,
            height: maxY - minY,
        });

        cursorX += localMaxW + groupPadX * 2 + 64;
        maxHeight = Math.max(maxHeight, maxY + 64);
    }

    const ungrouped = doc.tables.filter((t) => !assigned.has(t.name));

    if (ungrouped.length > 0) {
        const cols = Math.max(
            2,
            Math.min(4, Math.ceil(Math.sqrt(ungrouped.length))),
        );
        let localY = startY;

        for (let idx = 0; idx < ungrouped.length; idx += cols) {
            const rowTables = ungrouped.slice(idx, idx + cols);
            let localX = cursorX;
            let rowMaxH = 0;

            for (const table of rowTables) {
                const height = getErdTableHeight(table);
                const override = overrides[table.name];
                nodes.push({
                    table,
                    x: override?.x ?? localX,
                    y: override?.y ?? localY,
                    width: ERD_TABLE_WIDTH,
                    height,
                });
                localX += ERD_TABLE_WIDTH + colGap;
                rowMaxH = Math.max(rowMaxH, height);
            }

            localY += rowMaxH + rowGap;
        }

        maxHeight = Math.max(maxHeight, localY + 40);
    }

    const width =
        nodes.length > 0
            ? Math.max(...nodes.map((n) => n.x + n.width)) + 80
            : 800;
    const height =
        nodes.length > 0
            ? Math.max(maxHeight, ...nodes.map((n) => n.y + n.height)) + 80
            : 500;

    return { nodes, groups, width, height };
}

export function computeArchLayout(
    doc: DbmlDocument,
    overrides: Record<string, NodePosition>,
): DiagramLayout {
    const nodes: LaidOutNode[] = [];
    const groups: LaidOutGroup[] = [];
    const assigned = new Set<string>();

    const tableMap = new Map<string, DbmlTable>();

    for (const table of doc.tables) {
        tableMap.set(table.name, table);
    }

    const isHorizontal = doc.direction === 'LR';
    const nodeGap = 44;
    const zoneGap = 72;
    const padX = 28;
    const padTop = 46;
    const padBottom = 26;

    let cursorX = 56;
    let cursorY = 56;

    for (const group of doc.groups) {
        const groupTables = group.tables
            .map((name) => tableMap.get(name))
            .filter((table): table is DbmlTable => table !== undefined);

        if (groupTables.length === 0) {
            continue;
        }

        const zoneNodes: LaidOutNode[] = [];
        let innerX = cursorX + padX;
        let innerY = cursorY + padTop;

        for (const table of groupTables) {
            assigned.add(table.name);
            const h = getArchNodeHeight(table);
            const override = overrides[table.name];
            const node: LaidOutNode = {
                table,
                x: override?.x ?? innerX,
                y: override?.y ?? innerY,
                width: ARCH_NODE_WIDTH,
                height: h,
                groupName: group.name,
            };
            nodes.push(node);
            zoneNodes.push(node);

            if (isHorizontal) {
                innerY += h + nodeGap;
            } else {
                innerX += ARCH_NODE_WIDTH + nodeGap;
            }
        }

        const minX = Math.min(...zoneNodes.map((n) => n.x)) - padX;
        const minY = Math.min(...zoneNodes.map((n) => n.y)) - padTop;
        const maxX = Math.max(...zoneNodes.map((n) => n.x + n.width)) + padX;
        const maxY =
            Math.max(...zoneNodes.map((n) => n.y + n.height)) + padBottom;

        groups.push({
            group,
            x: minX,
            y: minY,
            width: maxX - minX,
            height: maxY - minY,
        });

        if (isHorizontal) {
            cursorX = maxX + zoneGap;
        } else {
            cursorY = maxY + zoneGap;
        }
    }

    const ungrouped = doc.tables.filter((t) => !assigned.has(t.name));

    if (ungrouped.length > 0) {
        let x = cursorX;
        let y = cursorY;

        for (const table of ungrouped) {
            const h = getArchNodeHeight(table);
            const override = overrides[table.name];
            nodes.push({
                table,
                x: override?.x ?? x,
                y: override?.y ?? y,
                width: ARCH_NODE_WIDTH,
                height: h,
            });

            if (isHorizontal) {
                y += h + nodeGap;
            } else {
                x += ARCH_NODE_WIDTH + nodeGap;
            }
        }
    }

    const width =
        nodes.length > 0
            ? Math.max(...nodes.map((n) => n.x + n.width)) + 90
            : 840;
    const height =
        nodes.length > 0
            ? Math.max(...nodes.map((n) => n.y + n.height)) + 90
            : 520;

    return { nodes, groups, width, height };
}
