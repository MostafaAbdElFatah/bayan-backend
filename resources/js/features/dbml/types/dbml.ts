export type DiagramType = 'erd' | 'arch';

export type LayoutDirection = 'LR' | 'TB';

export type Cardinality =
    | '>'
    | '>?'
    | '?>'
    | '?>?'
    | '<'
    | '<?'
    | '?<'
    | '?<?'
    | '-'
    | '-?'
    | '?-'
    | '?-?'
    | '<>'
    | '<>?'
    | '?<>'
    | '?<>?';

export interface DbmlFrontMatter {
    diagram_type?: string;
    title?: string;
    direction?: string;
    theme?: string;
    [key: string]: string | undefined;
}

export interface DbmlProject {
    name: string;
    databaseType?: string;
    note?: string;
    properties: Record<string, string>;
}

export interface DbmlEnumValue {
    name: string;
    note?: string;
}

export interface DbmlEnum {
    name: string;
    schema?: string;
    values: DbmlEnumValue[];
    line: number;
}

export interface DbmlColumn {
    name: string;
    type: string;
    pk: boolean;
    increment: boolean;
    notNull: boolean;
    unique: boolean;
    defaultValue?: string;
    note?: string;
    line: number;
}

export interface DbmlIndex {
    columns: string[];
    unique: boolean;
    pk: boolean;
    name?: string;
    type?: string;
    line: number;
}

export interface DbmlTable {
    id: string;
    name: string;
    schema?: string;
    alias?: string;
    headerColor?: string;
    color?: string;
    icon?: string;
    nodeType?: string;
    note?: string;
    columns: DbmlColumn[];
    indexes: DbmlIndex[];
    settings: Record<string, string>;
    line: number;
}

export interface DbmlTableGroup {
    name: string;
    color?: string;
    note?: string;
    tables: string[];
    line: number;
}

export interface DbmlRef {
    id: string;
    name?: string;
    fromTable: string;
    fromColumn: string;
    toTable: string;
    toColumn: string;
    cardinality: Cardinality;
    color?: string;
    label?: string;
    protocol?: string;
    onDelete?: string;
    onUpdate?: string;
    settings: Record<string, string>;
    line: number;
}

export interface DbmlDiagnostic {
    line: number;
    column: number;
    severity: 'error' | 'warning';
    message: string;
}

export interface DbmlDocument {
    frontMatter: DbmlFrontMatter;
    diagramType: DiagramType;
    direction: LayoutDirection;
    title: string;
    project?: DbmlProject;
    enums: DbmlEnum[];
    tables: DbmlTable[];
    groups: DbmlTableGroup[];
    refs: DbmlRef[];
    diagnostics: DbmlDiagnostic[];
}

export interface NodePosition {
    x: number;
    y: number;
}

export interface LaidOutNode {
    table: DbmlTable;
    x: number;
    y: number;
    width: number;
    height: number;
    groupName?: string;
}

export interface LaidOutGroup {
    group: DbmlTableGroup;
    x: number;
    y: number;
    width: number;
    height: number;
}

export interface DiagramLayout {
    nodes: LaidOutNode[];
    groups: LaidOutGroup[];
    width: number;
    height: number;
}

export interface DefaultConnectionInfo {
    driver: string;
    database: string;
}

export interface GenerateDbmlStats {
    driver: string;
    database: string;
    schema: string | null;
    tables: number;
    columns: number;
    references: number;
    enums: number;
}

export interface GenerateDbmlResponse {
    dbml: string;
    stats: GenerateDbmlStats;
}
