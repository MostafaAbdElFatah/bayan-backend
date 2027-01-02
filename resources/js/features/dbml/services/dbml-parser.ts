import type {
    Cardinality,
    DbmlColumn,
    DbmlDiagnostic,
    DbmlDocument,
    DbmlEnum,
    DbmlEnumValue,
    DbmlFrontMatter,
    DbmlIndex,
    DbmlProject,
    DbmlRef,
    DbmlTable,
    DbmlTableGroup,
    DiagramType,
    LayoutDirection,
} from '../types/dbml';

interface FrontMatterResult {
    frontMatter: DbmlFrontMatter;
    body: string;
    lineOffset: number;
}

export function extractFrontMatter(source: string): FrontMatterResult {
    const normalized = source.replace(/\r\n/g, '\n');

    if (!normalized.startsWith('---\n') && normalized !== '---') {
        return { frontMatter: {}, body: normalized, lineOffset: 0 };
    }

    const closingIndex = normalized.indexOf('\n---', 3);

    if (closingIndex === -1) {
        return { frontMatter: {}, body: normalized, lineOffset: 0 };
    }

    const rawYaml = normalized.slice(4, closingIndex);
    const afterClosing = normalized.slice(closingIndex + 4);
    const body = afterClosing.startsWith('\n')
        ? afterClosing.slice(1)
        : afterClosing;
    const lineOffset = rawYaml.split('\n').length + 2;

    const frontMatter: DbmlFrontMatter = {};

    for (const line of rawYaml.split('\n')) {
        const trimmed = line.trim();

        if (trimmed === '' || trimmed.startsWith('#')) {
            continue;
        }

        const colonIndex = trimmed.indexOf(':');

        if (colonIndex === -1) {
            continue;
        }

        const key = trimmed.slice(0, colonIndex).trim();
        const rawValue = trimmed.slice(colonIndex + 1).trim();
        const value = stripQuotes(rawValue);

        if (key !== '') {
            frontMatter[key] = value;
        }
    }

    return { frontMatter, body, lineOffset };
}

function stripQuotes(value: string): string {
    const trimmed = value.trim();

    if (
        (trimmed.startsWith('"') && trimmed.endsWith('"')) ||
        (trimmed.startsWith("'") && trimmed.endsWith("'")) ||
        (trimmed.startsWith('`') && trimmed.endsWith('`'))
    ) {
        return trimmed
            .slice(1, -1)
            .replace(/\\'/g, "'")
            .replace(/\\"/g, '"')
            .replace(/\\\\/g, '\\');
    }

    return trimmed;
}

function stripInlineComment(line: string): string {
    let quote: string | null = null;
    let escaped = false;

    for (let i = 0; i < line.length; i += 1) {
        const ch = line[i];

        if (escaped) {
            escaped = false;
            continue;
        }

        if (ch === '\\' && quote !== null) {
            escaped = true;
            continue;
        }

        if (quote !== null) {
            if (ch === quote) {
                quote = null;
            }
            continue;
        }

        if (ch === '"' || ch === "'" || ch === '`') {
            quote = ch;
            continue;
        }

        if (ch === '/' && line[i + 1] === '/') {
            return line.slice(0, i);
        }
    }

    return line;
}

function parseSettingsBlock(raw: string): Record<string, string> {
    const settings: Record<string, string> = {};
    const parts: string[] = [];
    let current = '';
    let quote: string | null = null;
    let escaped = false;

    for (let i = 0; i < raw.length; i += 1) {
        const ch = raw[i];

        if (escaped) {
            current += ch;
            escaped = false;
            continue;
        }

        if (ch === '\\' && quote !== null) {
            current += ch;
            escaped = true;
            continue;
        }

        if (quote !== null) {
            current += ch;

            if (ch === quote) {
                quote = null;
            }
            continue;
        }

        if (ch === '"' || ch === "'" || ch === '`') {
            quote = ch;
            current += ch;
            continue;
        }

        if (ch === ',') {
            parts.push(current.trim());
            current = '';
            continue;
        }

        current += ch;
    }

    if (current.trim() !== '') {
        parts.push(current.trim());
    }

    for (const part of parts) {
        const colonIndex = part.indexOf(':');

        if (colonIndex === -1) {
            const flag = part.trim().toLowerCase().replace(/\s+/g, ' ');

            if (flag !== '') {
                settings[flag] = 'true';
            }
            continue;
        }

        const key = part.slice(0, colonIndex).trim().toLowerCase();
        const value = stripQuotes(part.slice(colonIndex + 1).trim());

        if (key !== '') {
            settings[key] = value;
        }
    }

    return settings;
}

function extractTrailingSettings(text: string): {
    content: string;
    settings: Record<string, string>;
} {
    const trimmed = text.trim();

    if (!trimmed.endsWith(']')) {
        return { content: trimmed, settings: {} };
    }

    let depth = 0;
    let quote: string | null = null;
    let escaped = false;

    for (let i = trimmed.length - 1; i >= 0; i -= 1) {
        const ch = trimmed[i];

        if (escaped) {
            escaped = false;
            continue;
        }

        if (quote !== null) {
            if (ch === quote) {
                if (trimmed[i - 1] === '\\') {
                    escaped = true;
                    continue;
                }
                quote = null;
            }
            continue;
        }

        if (ch === '"' || ch === "'" || ch === '`') {
            quote = ch;
            continue;
        }

        if (ch === ']') {
            depth += 1;
        } else if (ch === '[') {
            depth -= 1;

            if (depth === 0) {
                const inside = trimmed.slice(i + 1, -1);
                const before = trimmed.slice(0, i).trim();

                return {
                    content: before,
                    settings: parseSettingsBlock(inside),
                };
            }
        }
    }

    return { content: trimmed, settings: {} };
}

function parseQualifiedName(raw: string): { schema?: string; name: string } {
    const parts: string[] = [];
    let current = '';
    let inQuotes = false;

    for (let i = 0; i < raw.length; i += 1) {
        const ch = raw[i];

        if (ch === '"' || ch === "'") {
            inQuotes = !inQuotes;
            continue;
        }

        if (ch === '.' && !inQuotes) {
            if (current.trim() !== '') {
                parts.push(current.trim());
            }
            current = '';
            continue;
        }

        current += ch;
    }

    if (current.trim() !== '') {
        parts.push(current.trim());
    }

    if (parts.length >= 2) {
        return {
            schema: parts.slice(0, -1).join('.'),
            name: parts[parts.length - 1],
        };
    }

    return { name: parts[0] ?? raw.trim() };
}

function parseEndpoint(raw: string): { table: string; column: string } | null {
    const cleaned = raw.trim();
    const parts: string[] = [];
    let current = '';
    let inQuotes = false;

    for (let i = 0; i < cleaned.length; i += 1) {
        const ch = cleaned[i];

        if (ch === '"' || ch === "'") {
            inQuotes = !inQuotes;
            continue;
        }

        if (ch === '.' && !inQuotes) {
            parts.push(current.trim());
            current = '';
            continue;
        }

        current += ch;
    }

    if (current.trim() !== '') {
        parts.push(current.trim());
    }

    if (parts.length === 1) {
        return { table: parts[0], column: '' };
    }

    if (parts.length === 2) {
        return { table: parts[0], column: parts[1] };
    }

    if (parts.length >= 3) {
        return {
            table: parts[parts.length - 2],
            column: parts[parts.length - 1],
        };
    }

    return null;
}

function parseRefExpression(
    expr: string,
    line: number,
    settings: Record<string, string>,
    name?: string,
    defaultFromTable?: string,
    defaultFromColumn?: string,
): DbmlRef | null {
    const match = expr.match(
        /^(.*?)\s*(\?<>\?|<>\?|\?<>|\?>\?|>\?|\?>|\?<\?|<\?|\?<|\?-\?|-\?|\?-|<>|>|<|-)\s*(.*)$/,
    );

    if (!match) {
        return null;
    }

    const cardinality = match[2] as Cardinality;
    const leftRaw = match[1].trim();
    const rightRaw = match[3].trim();

    const left =
        leftRaw === '' && defaultFromTable
            ? { table: defaultFromTable, column: defaultFromColumn ?? '' }
            : parseEndpoint(leftRaw);
    const right = parseEndpoint(rightRaw);

    if (!left || !right || left.table === '' || right.table === '') {
        return null;
    }

    return {
        id: `${left.table}.${left.column}->${right.table}.${right.column}:${line}`,
        name,
        fromTable: left.table,
        fromColumn: left.column,
        toTable: right.table,
        toColumn: right.column,
        cardinality,
        color: settings.color,
        label: settings.label,
        protocol: settings.protocol,
        onDelete: settings.delete,
        onUpdate: settings.update,
        settings,
        line,
    };
}

function tokenizeLine(line: string): string[] {
    const tokens: string[] = [];
    let current = '';
    let quote: string | null = null;
    let parenDepth = 0;

    for (let i = 0; i < line.length; i += 1) {
        const ch = line[i];

        if (quote !== null) {
            current += ch;

            if (ch === quote && line[i - 1] !== '\\') {
                quote = null;
            }
            continue;
        }

        if (ch === '"' || ch === "'" || ch === '`') {
            quote = ch;
            current += ch;
            continue;
        }

        if (ch === '(') {
            parenDepth += 1;
            current += ch;
            continue;
        }

        if (ch === ')') {
            parenDepth = Math.max(0, parenDepth - 1);
            current += ch;
            continue;
        }

        if (/\s/.test(ch) && parenDepth === 0) {
            if (current !== '') {
                tokens.push(current);
                current = '';
            }
            continue;
        }

        current += ch;
    }

    if (current !== '') {
        tokens.push(current);
    }

    return tokens;
}

export function parseDbml(source: string): DbmlDocument {
    const { frontMatter, body, lineOffset } = extractFrontMatter(source);
    const lines = body.split('\n');

    const diagramType: DiagramType =
        frontMatter.diagram_type?.toLowerCase() === 'arch' ? 'arch' : 'erd';
    const direction: LayoutDirection =
        frontMatter.direction?.toUpperCase() === 'TB' ? 'TB' : 'LR';

    const diagnostics: DbmlDiagnostic[] = [];
    const tables: DbmlTable[] = [];
    const enums: DbmlEnum[] = [];
    const groups: DbmlTableGroup[] = [];
    const refs: DbmlRef[] = [];
    let project: DbmlProject | undefined;

    let inBlockComment = false;
    let currentBlock:
        | { kind: 'project'; data: DbmlProject; startLine: number }
        | { kind: 'enum'; data: DbmlEnum; startLine: number }
        | {
              kind: 'table';
              data: DbmlTable;
              subBlock: 'indexes' | 'note' | null;
              startLine: number;
          }
        | { kind: 'group'; data: DbmlTableGroup; startLine: number }
        | { kind: 'ref'; name?: string; startLine: number }
        | null = null;

    for (let i = 0; i < lines.length; i += 1) {
        const lineNumber = i + 1 + lineOffset;
        let rawLine = lines[i];

        if (inBlockComment) {
            const endIdx = rawLine.indexOf('*/');

            if (endIdx === -1) {
                continue;
            }
            rawLine = rawLine.slice(endIdx + 2);
            inBlockComment = false;
        }

        const blockStart = rawLine.indexOf('/*');

        if (blockStart !== -1) {
            const blockEnd = rawLine.indexOf('*/', blockStart + 2);

            if (blockEnd === -1) {
                rawLine = rawLine.slice(0, blockStart);
                inBlockComment = true;
            } else {
                rawLine =
                    rawLine.slice(0, blockStart) + rawLine.slice(blockEnd + 2);
            }
        }

        const trimmed = stripInlineComment(rawLine).trim();

        if (trimmed === '') {
            continue;
        }

        if (currentBlock === null) {
            const projectMatch = trimmed.match(/^Project\s+(.+?)\s*\{$/i);

            if (projectMatch) {
                project = {
                    name: stripQuotes(projectMatch[1]),
                    properties: {},
                };
                currentBlock = {
                    kind: 'project',
                    data: project,
                    startLine: lineNumber,
                };
                continue;
            }

            const enumMatch = trimmed.match(/^Enum\s+(.+?)\s*\{$/i);

            if (enumMatch) {
                const { schema, name } = parseQualifiedName(enumMatch[1]);
                const enumDef: DbmlEnum = {
                    name,
                    schema,
                    values: [],
                    line: lineNumber,
                };
                enums.push(enumDef);
                currentBlock = {
                    kind: 'enum',
                    data: enumDef,
                    startLine: lineNumber,
                };
                continue;
            }

            const groupMatch = trimmed.match(/^TableGroup\s+(.+?)\s*\{$/i);

            if (groupMatch) {
                const { content, settings } = extractTrailingSettings(
                    groupMatch[1],
                );
                const groupDef: DbmlTableGroup = {
                    name: stripQuotes(content),
                    color: settings.color,
                    note: settings.note,
                    tables: [],
                    line: lineNumber,
                };
                groups.push(groupDef);
                currentBlock = {
                    kind: 'group',
                    data: groupDef,
                    startLine: lineNumber,
                };
                continue;
            }

            const tableMatch = trimmed.match(/^Table\s+(.+?)\s*\{$/i);

            if (tableMatch) {
                const { content, settings } = extractTrailingSettings(
                    tableMatch[1],
                );
                const aliasMatch = content.match(/^(.+?)\s+as\s+(.+)$/i);
                const namePart = aliasMatch ? aliasMatch[1] : content;
                const alias = aliasMatch
                    ? stripQuotes(aliasMatch[2])
                    : undefined;
                const { schema, name } = parseQualifiedName(namePart);

                if (
                    tables.some(
                        (existing) =>
                            existing.name === name &&
                            existing.schema === schema,
                    )
                ) {
                    diagnostics.push({
                        line: lineNumber,
                        column: 1,
                        severity: 'warning',
                        message: `Duplicate table declaration "${name}".`,
                    });
                }

                const tableDef: DbmlTable = {
                    id: schema ? `${schema}.${name}` : name,
                    name,
                    schema,
                    alias,
                    headerColor: settings.headercolor,
                    color: settings.color ?? settings.headercolor,
                    icon: settings.icon,
                    nodeType: settings.type,
                    note: settings.note,
                    columns: [],
                    indexes: [],
                    settings,
                    line: lineNumber,
                };
                tables.push(tableDef);
                currentBlock = {
                    kind: 'table',
                    data: tableDef,
                    subBlock: null,
                    startLine: lineNumber,
                };
                continue;
            }

            const refBlockMatch = trimmed.match(/^Ref(?:\s+([^:]+?))?\s*\{$/i);

            if (refBlockMatch) {
                currentBlock = {
                    kind: 'ref',
                    name: refBlockMatch[1]
                        ? stripQuotes(refBlockMatch[1])
                        : undefined,
                    startLine: lineNumber,
                };
                continue;
            }

            const refLineMatch = trimmed.match(
                /^Ref(?:\s+([^:]+?))?\s*:\s*(.+)$/i,
            );

            if (refLineMatch) {
                const refName = refLineMatch[1]
                    ? stripQuotes(refLineMatch[1])
                    : undefined;
                const { content, settings } = extractTrailingSettings(
                    refLineMatch[2],
                );
                const parsedRef = parseRefExpression(
                    content,
                    lineNumber,
                    settings,
                    refName,
                );

                if (parsedRef) {
                    refs.push(parsedRef);
                } else {
                    diagnostics.push({
                        line: lineNumber,
                        column: 1,
                        severity: 'error',
                        message: `Could not parse Ref statement: "${trimmed}".`,
                    });
                }
                continue;
            }

            diagnostics.push({
                line: lineNumber,
                column: 1,
                severity: 'warning',
                message: `Unrecognized top-level statement: "${trimmed.slice(0, 48)}".`,
            });
            continue;
        }

        if (trimmed === '}') {
            if (
                currentBlock.kind === 'table' &&
                currentBlock.subBlock !== null
            ) {
                currentBlock.subBlock = null;
            } else {
                currentBlock = null;
            }
            continue;
        }

        if (currentBlock.kind === 'project') {
            const propMatch = trimmed.match(
                /^([a-zA-Z_][a-zA-Z0-9_]*)\s*:\s*(.+)$/,
            );

            if (propMatch) {
                const key = propMatch[1];
                const val = stripQuotes(propMatch[2]);
                currentBlock.data.properties[key] = val;

                if (key.toLowerCase() === 'database_type') {
                    currentBlock.data.databaseType = val;
                } else if (key.toLowerCase() === 'note') {
                    currentBlock.data.note = val;
                }
            }
            continue;
        }

        if (currentBlock.kind === 'enum') {
            const { content, settings } = extractTrailingSettings(trimmed);
            const valueName = stripQuotes(content);

            if (valueName !== '') {
                const enumVal: DbmlEnumValue = {
                    name: valueName,
                    note: settings.note,
                };
                currentBlock.data.values.push(enumVal);
            }
            continue;
        }

        if (currentBlock.kind === 'group') {
            const tableName = stripQuotes(trimmed.replace(/,$/, ''));

            if (tableName !== '') {
                currentBlock.data.tables.push(tableName);
            }
            continue;
        }

        if (currentBlock.kind === 'ref') {
            const { content, settings } = extractTrailingSettings(trimmed);
            const parsedRef = parseRefExpression(
                content,
                lineNumber,
                settings,
                currentBlock.name,
            );

            if (parsedRef) {
                refs.push(parsedRef);
            } else {
                diagnostics.push({
                    line: lineNumber,
                    column: 1,
                    severity: 'error',
                    message: `Invalid relationship inside Ref block: "${trimmed}".`,
                });
            }
            continue;
        }

        if (currentBlock.kind === 'table') {
            if (currentBlock.subBlock === 'note') {
                const noteText = stripQuotes(trimmed);
                currentBlock.data.note = currentBlock.data.note
                    ? `${currentBlock.data.note}\n${noteText}`
                    : noteText;
                continue;
            }

            if (currentBlock.subBlock === 'indexes') {
                const { content, settings } = extractTrailingSettings(trimmed);
                const cleaned =
                    content.startsWith('(') && content.endsWith(')')
                        ? content.slice(1, -1)
                        : content;
                const columns = cleaned
                    .split(',')
                    .map((col) => stripQuotes(col))
                    .filter((col) => col !== '');

                if (columns.length > 0) {
                    const isPkIndex =
                        settings.pk === 'true' ||
                        settings['primary key'] === 'true';
                    const indexDef: DbmlIndex = {
                        columns,
                        unique: settings.unique === 'true' || isPkIndex,
                        pk: isPkIndex,
                        name: settings.name,
                        type: settings.type,
                        line: lineNumber,
                    };
                    currentBlock.data.indexes.push(indexDef);

                    if (isPkIndex) {
                        const pkColumns = new Set(columns);

                        for (const col of currentBlock.data.columns) {
                            if (pkColumns.has(col.name)) {
                                col.pk = true;
                                col.notNull = true;
                            }
                        }
                    }
                }
                continue;
            }

            if (/^indexes\s*\{$/i.test(trimmed)) {
                currentBlock.subBlock = 'indexes';
                continue;
            }

            if (/^Note\s*\{$/i.test(trimmed)) {
                currentBlock.subBlock = 'note';
                continue;
            }

            const noteMatch = trimmed.match(/^Note\s*:\s*(.+)$/i);

            if (noteMatch) {
                currentBlock.data.note = stripQuotes(noteMatch[1]);
                continue;
            }

            const { content, settings } = extractTrailingSettings(trimmed);
            const tokens = tokenizeLine(content);

            if (tokens.length < 2) {
                diagnostics.push({
                    line: lineNumber,
                    column: 1,
                    severity: 'warning',
                    message: `Expected "<column> <type>" in table "${currentBlock.data.name}".`,
                });
                continue;
            }

            const colName = stripQuotes(tokens[0]);
            const colType = stripQuotes(tokens.slice(1).join(' '));
            const columnDef: DbmlColumn = {
                name: colName,
                type: colType,
                pk:
                    settings.pk === 'true' ||
                    settings['primary key'] === 'true',
                increment: settings.increment === 'true',
                notNull:
                    settings['not null'] === 'true' ||
                    settings.pk === 'true' ||
                    settings['primary key'] === 'true',
                unique: settings.unique === 'true',
                defaultValue: settings.default,
                note: settings.note,
                line: lineNumber,
            };
            currentBlock.data.columns.push(columnDef);

            if (settings.ref) {
                const inlineRef = parseRefExpression(
                    `${currentBlock.data.name}.${colName} ${settings.ref}`,
                    lineNumber,
                    settings,
                    undefined,
                    currentBlock.data.name,
                    colName,
                );

                if (inlineRef) {
                    refs.push(inlineRef);
                }
            }
        }
    }

    if (currentBlock !== null) {
        diagnostics.push({
            line: currentBlock.startLine,
            column: 1,
            severity: 'error',
            message: `Unclosed "${currentBlock.kind}" block (missing "}").`,
        });
    }

    // Resolve aliases and warn about unknown table refs
    const tableByNameOrAlias = new Map<string, DbmlTable>();

    for (const table of tables) {
        tableByNameOrAlias.set(table.name, table);
        tableByNameOrAlias.set(table.id, table);

        if (table.alias) {
            tableByNameOrAlias.set(table.alias, table);
        }
    }

    for (const ref of refs) {
        const fromTable = tableByNameOrAlias.get(ref.fromTable);
        const toTable = tableByNameOrAlias.get(ref.toTable);

        if (fromTable) {
            ref.fromTable = fromTable.name;
        } else {
            diagnostics.push({
                line: ref.line,
                column: 1,
                severity: 'warning',
                message: `Ref references unknown table "${ref.fromTable}".`,
            });
        }

        if (toTable) {
            ref.toTable = toTable.name;
        } else {
            diagnostics.push({
                line: ref.line,
                column: 1,
                severity: 'warning',
                message: `Ref references unknown table "${ref.toTable}".`,
            });
        }
    }

    return {
        frontMatter,
        diagramType,
        direction,
        title:
            frontMatter.title ??
            project?.name ??
            (diagramType === 'arch' ? 'Architecture Diagram' : 'Database ERD'),
        project,
        enums,
        tables,
        groups,
        refs,
        diagnostics,
    };
}
