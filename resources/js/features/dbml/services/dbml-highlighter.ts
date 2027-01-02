export type TokenType =
    | 'plain'
    | 'comment'
    | 'frontmatter-fence'
    | 'frontmatter-key'
    | 'frontmatter-value'
    | 'keyword'
    | 'setting-key'
    | 'string'
    | 'number'
    | 'operator'
    | 'type'
    | 'punctuation';

export interface DbmlToken {
    type: TokenType;
    text: string;
}

const KEYWORDS = new Set([
    'Table',
    'Ref',
    'Enum',
    'TableGroup',
    'Project',
    'Note',
    'indexes',
    'as',
    'pk',
    'increment',
    'unique',
    'not',
    'null',
    'true',
    'false',
]);

const SETTING_KEYS = new Set([
    'default',
    'note',
    'ref',
    'delete',
    'update',
    'headercolor',
    'color',
    'icon',
    'type',
    'label',
    'protocol',
    'name',
    'database_type',
    'primary',
    'key',
]);

const COMMON_TYPES =
    /^(?:bigserial|serial|smallserial|bigint|integer|int2|int4|int8|int|smallint|tinyint|mediumint|varchar|nvarchar|char|text|longtext|mediumtext|jsonb|json|uuid|boolean|bool|timestamp|timestamptz|datetime|date|time|numeric|decimal|float|float4|float8|double|real|bytea|blob|enum|inet|cidr|tsvector|vector)\b/i;

export function tokenizeDbmlLine(
    line: string,
    zone: 'frontmatter-fence' | 'frontmatter' | 'body',
): DbmlToken[] {
    if (zone === 'frontmatter-fence') {
        return [{ type: 'frontmatter-fence', text: line }];
    }

    if (zone === 'frontmatter') {
        const commentIdx = line.indexOf('#');

        if (commentIdx !== -1 && line.slice(0, commentIdx).trim() === '') {
            return [{ type: 'comment', text: line }];
        }

        const colonIdx = line.indexOf(':');

        if (colonIdx !== -1) {
            return [
                { type: 'frontmatter-key', text: line.slice(0, colonIdx) },
                { type: 'punctuation', text: ':' },
                {
                    type: 'frontmatter-value',
                    text: line.slice(colonIdx + 1),
                },
            ];
        }

        return [{ type: 'plain', text: line }];
    }

    const tokens: DbmlToken[] = [];
    let i = 0;

    while (i < line.length) {
        const ch = line[i];

        if (ch === '/' && line[i + 1] === '/') {
            tokens.push({ type: 'comment', text: line.slice(i) });
            break;
        }

        if (ch === '"' || ch === "'" || ch === '`') {
            const quote = ch;
            let end = i + 1;

            while (end < line.length) {
                if (line[end] === '\\') {
                    end += 2;
                    continue;
                }

                if (line[end] === quote) {
                    end += 1;
                    break;
                }
                end += 1;
            }

            tokens.push({ type: 'string', text: line.slice(i, end) });
            i = end;
            continue;
        }

        const operatorMatch = line
            .slice(i)
            .match(
                /^(?:\?<>\?|<>\?|\?<>|\?>\?|>\?|\?>|\?<\?|<\?|\?<|\?-\?|-\?|\?-|<>|>|<|-)/,
            );

        if (operatorMatch) {
            tokens.push({ type: 'operator', text: operatorMatch[0] });
            i += operatorMatch[0].length;
            continue;
        }

        if ('{}[]():,.'.includes(ch)) {
            tokens.push({ type: 'punctuation', text: ch });
            i += 1;
            continue;
        }

        if (ch === '#' && /[0-9a-fA-F]/.test(line[i + 1] ?? '')) {
            const hexMatch = line.slice(i).match(/^#[0-9a-fA-F]{3,8}/);

            if (hexMatch) {
                tokens.push({ type: 'string', text: hexMatch[0] });
                i += hexMatch[0].length;
                continue;
            }
        }

        if (/[0-9]/.test(ch)) {
            const numMatch = line.slice(i).match(/^\d+(?:\.\d+)?/);

            if (numMatch) {
                tokens.push({ type: 'number', text: numMatch[0] });
                i += numMatch[0].length;
                continue;
            }
        }

        if (/[a-zA-Z_]/.test(ch)) {
            const wordMatch = line.slice(i).match(/^[a-zA-Z_][a-zA-Z0-9_]*/);

            if (wordMatch) {
                const word = wordMatch[0];
                const rest = line.slice(i + word.length);

                if (
                    SETTING_KEYS.has(word.toLowerCase()) &&
                    /^\s*:/.test(rest)
                ) {
                    tokens.push({ type: 'setting-key', text: word });
                } else if (
                    KEYWORDS.has(word) ||
                    KEYWORDS.has(word.toLowerCase())
                ) {
                    tokens.push({ type: 'keyword', text: word });
                } else if (COMMON_TYPES.test(word)) {
                    tokens.push({ type: 'type', text: word });
                } else {
                    tokens.push({ type: 'plain', text: word });
                }

                i += word.length;
                continue;
            }
        }

        tokens.push({ type: 'plain', text: ch });
        i += 1;
    }

    return tokens;
}

export function tokenizeDbmlDocument(source: string): DbmlToken[][] {
    const lines = source.replace(/\r\n/g, '\n').split('\n');
    const result: DbmlToken[][] = [];

    let hasFrontMatter = lines[0]?.trim() === '---';
    let frontMatterClosed = false;

    for (let i = 0; i < lines.length; i += 1) {
        const line = lines[i];

        if (hasFrontMatter && !frontMatterClosed) {
            if (i === 0) {
                result.push(tokenizeDbmlLine(line, 'frontmatter-fence'));
                continue;
            }

            if (line.trim() === '---') {
                frontMatterClosed = true;
                result.push(tokenizeDbmlLine(line, 'frontmatter-fence'));
                continue;
            }

            result.push(tokenizeDbmlLine(line, 'frontmatter'));
            continue;
        }

        result.push(tokenizeDbmlLine(line, 'body'));
    }

    return result;
}
