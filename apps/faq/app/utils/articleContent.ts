/**
 * Article content is untrusted text. It is parsed into a small block/inline model and rendered through Vue
 * templates (which escape text), so no raw HTML is ever injected. HTML tags typed in the content are shown as text.
 */
export type InlineNode =
    | { type: 'text'; text: string }
    | { type: 'bold'; text: string }
    | { type: 'code'; text: string }
    | { type: 'link'; text: string; href: string };

export type ContentBlock =
    | { type: 'heading'; level: 2 | 3; inlines: InlineNode[] }
    | { type: 'paragraph'; inlines: InlineNode[] }
    | { type: 'list'; ordered: boolean; items: InlineNode[][] }
    | { type: 'code'; text: string };

const SAFE_LINK_PATTERN = /^(https?:\/\/[^\s<>"']+|mailto:[^\s<>"']+)$/i;
const INLINE_PATTERN = /(\*\*[^*\n]+\*\*|`[^`\n]+`|\[[^\]\n]+\]\([^)\s]+\)|https?:\/\/[^\s<>"']+)/g;

export function isSafeHref(value: string): boolean {
    return SAFE_LINK_PATTERN.test(value.trim());
}

export function parseInline(source: string): InlineNode[] {
    const nodes: InlineNode[] = [];
    let cursor = 0;

    for (const match of source.matchAll(INLINE_PATTERN)) {
        const token = match[0];
        const index = match.index ?? 0;

        if (index > cursor) {
            nodes.push({ type: 'text', text: source.slice(cursor, index) });
        }

        cursor = index + token.length;

        if (token.startsWith('**')) {
            nodes.push({ type: 'bold', text: token.slice(2, -2) });
            continue;
        }

        if (token.startsWith('`')) {
            nodes.push({ type: 'code', text: token.slice(1, -1) });
            continue;
        }

        if (token.startsWith('[')) {
            const separator = token.lastIndexOf('](');
            const label = token.slice(1, separator);
            const href = token.slice(separator + 2, -1);

            if (isSafeHref(href)) {
                nodes.push({ type: 'link', text: label, href });
                continue;
            }

            nodes.push({ type: 'text', text: label });
            continue;
        }

        nodes.push({ type: 'link', text: token, href: token });
    }

    if (cursor < source.length) {
        nodes.push({ type: 'text', text: source.slice(cursor) });
    }

    return nodes;
}

export function parseArticleContent(raw: string | null | undefined): ContentBlock[] {
    if (typeof raw !== 'string' || raw.trim() === '') {
        return [];
    }

    const lines = raw.replace(/\r\n?/g, '\n').split('\n');
    const blocks: ContentBlock[] = [];
    let paragraph: string[] = [];
    let list: { ordered: boolean; items: InlineNode[][] } | null = null;
    let code: string[] | null = null;

    function flushParagraph(): void {
        if (paragraph.length === 0) {
            return;
        }

        blocks.push({ type: 'paragraph', inlines: parseInline(paragraph.join(' ')) });
        paragraph = [];
    }

    function flushList(): void {
        if (list === null) {
            return;
        }

        blocks.push({ type: 'list', ordered: list.ordered, items: list.items });
        list = null;
    }

    for (const line of lines) {
        if (line.trim().startsWith('```')) {
            if (code === null) {
                flushParagraph();
                flushList();
                code = [];
                continue;
            }

            blocks.push({ type: 'code', text: code.join('\n') });
            code = null;
            continue;
        }

        if (code !== null) {
            code.push(line);
            continue;
        }

        const trimmed = line.trim();

        if (trimmed === '') {
            flushParagraph();
            flushList();
            continue;
        }

        const heading = /^(#{1,6})\s+(.+)$/.exec(trimmed);

        if (heading) {
            flushParagraph();
            flushList();
            blocks.push({ type: 'heading', level: heading[1].length <= 2 ? 2 : 3, inlines: parseInline(heading[2]) });
            continue;
        }

        const item = /^(?:([-*])|(\d+)[.)])\s+(.+)$/.exec(trimmed);

        if (item) {
            flushParagraph();
            const ordered = item[2] !== undefined;

            if (list !== null && list.ordered !== ordered) {
                flushList();
            }

            if (list === null) {
                list = { ordered, items: [] };
            }

            list.items.push(parseInline(item[3]));
            continue;
        }

        flushList();
        paragraph.push(trimmed);
    }

    if (code !== null) {
        blocks.push({ type: 'code', text: code.join('\n') });
    }

    flushParagraph();
    flushList();

    return blocks;
}
