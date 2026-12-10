/**
 * A small Markdown reader for AI answers.
 *
 * It covers the subset an assistant actually uses: headings, paragraphs, lists,
 * quotes, dividers, tables and fenced code blocks, plus bold, italics, inline
 * code, links and images. Nothing is turned into raw HTML, so an answer can
 * never inject markup into the page, links are limited to http, https and
 * mailto, and images must come from the tutor's local cache, an attached
 * course material, or an https URL.
 */

export type MarkdownBlock =
    | { type: 'heading'; level: 1 | 2 | 3 | 4 | 5 | 6; text: string }
    | { type: 'paragraph'; text: string }
    | { type: 'list'; ordered: boolean; items: string[] }
    | { type: 'code'; language: string; code: string }
    | { type: 'quote'; text: string }
    | { type: 'divider' }
    | { type: 'table'; header: string[]; rows: string[][] };

export type InlineToken =
    | { type: 'text'; value: string }
    | { type: 'strong'; value: string }
    | { type: 'emphasis'; value: string }
    | { type: 'inlineCode'; value: string }
    | { type: 'link'; value: string; href: string }
    | { type: 'image'; value: string; src: string; width?: number };

const FENCE = /^```\s*([a-zA-Z0-9+#._-]*)\s*$/;
const CLOSING_FENCE = /^```\s*$/;
const HEADING = /^(#{1,6})\s+(.*)$/;
const UNORDERED_ITEM = /^[-*+]\s+(.*)$/;
const ORDERED_ITEM = /^\d+[.)]\s+(.*)$/;
const QUOTE = /^>\s?(.*)$/;
const DIVIDER = /^(\*{3,}|_{3,}|-\s?-\s?-.*)$/;

const INLINE = /(!\[[^\]]*\]\([^)\s]+(?:\s+"[^"]*")?\)|\*\*[^*]+\*\*|__[^_]+__|`[^`]+`|\*[^*\n]+\*|_[^_\n]+_|\[[^\]]+\]\([^)\s]+\))/;

/** Split an answer into the blocks the renderer knows how to draw. */
export function parseMarkdown(source: string): MarkdownBlock[] {
    const lines = source.replace(/\r\n/g, '\n').split('\n');
    const blocks: MarkdownBlock[] = [];
    let index = 0;

    while (index < lines.length) {
        const line = lines[index];

        if (line.trim() === '') {
            index += 1;
            continue;
        }

        const fence = line.match(FENCE);

        if (fence) {
            const language = (fence[1] ?? '').toLowerCase();
            const body: string[] = [];
            index += 1;

            while (index < lines.length && !CLOSING_FENCE.test(lines[index])) {
                body.push(lines[index]);
                index += 1;
            }

            index += 1;
            blocks.push({ type: 'code', language, code: body.join('\n') });
            continue;
        }

        const heading = line.match(HEADING);

        if (heading) {
            blocks.push({
                type: 'heading',
                level: heading[1].length as 1 | 2 | 3 | 4 | 5 | 6,
                text: heading[2].trim(),
            });
            index += 1;
            continue;
        }

        if (DIVIDER.test(line.trim())) {
            blocks.push({ type: 'divider' });
            index += 1;
            continue;
        }

        if (isTableRow(line) && index + 1 < lines.length && isTableSeparator(lines[index + 1])) {
            const header = splitTableRow(line);
            index += 2;
            const rows: string[][] = [];

            while (index < lines.length && isTableRow(lines[index])) {
                rows.push(splitTableRow(lines[index]));
                index += 1;
            }

            blocks.push({ type: 'table', header, rows });
            continue;
        }

        const quote = line.match(QUOTE);

        if (quote) {
            const parts: string[] = [];

            while (index < lines.length) {
                const match = lines[index].match(QUOTE);

                if (!match) {
                    break;
                }

                parts.push(match[1].trim());
                index += 1;
            }

            blocks.push({ type: 'quote', text: parts.join(' ') });
            continue;
        }

        const ordered = ORDERED_ITEM.test(line);

        if (ordered || UNORDERED_ITEM.test(line)) {
            const items: string[] = [];

            while (index < lines.length) {
                const match = ordered
                    ? lines[index].match(ORDERED_ITEM)
                    : lines[index].match(UNORDERED_ITEM);

                if (!match) {
                    break;
                }

                items.push(match[1].trim());
                index += 1;
            }

            blocks.push({ type: 'list', ordered, items });
            continue;
        }

        const paragraph: string[] = [];

        while (index < lines.length) {
            const candidate = lines[index];

            if (
                candidate.trim() === '' ||
                FENCE.test(candidate) ||
                HEADING.test(candidate) ||
                DIVIDER.test(candidate.trim()) ||
                QUOTE.test(candidate) ||
                (isTableRow(candidate) &&
                    index + 1 < lines.length &&
                    isTableSeparator(lines[index + 1])) ||
                UNORDERED_ITEM.test(candidate) ||
                ORDERED_ITEM.test(candidate)
            ) {
                break;
            }

            paragraph.push(candidate.trim());
            index += 1;
        }

        if (paragraph.length > 0) {
            blocks.push({ type: 'paragraph', text: paragraph.join(' ') });
        }
    }

    return blocks;
}

/** Split a line into the inline pieces the renderer knows how to draw. */
export function parseInline(text: string): InlineToken[] {
    const tokens: InlineToken[] = [];
    let rest = text;

    while (rest.length > 0) {
        const match = rest.match(INLINE);

        if (!match || match.index === undefined) {
            tokens.push({ type: 'text', value: rest });
            break;
        }

        if (match.index > 0) {
            tokens.push({ type: 'text', value: rest.slice(0, match.index) });
        }

        const raw = match[0];

        if (raw.startsWith('**') || raw.startsWith('__')) {
            tokens.push({ type: 'strong', value: raw.slice(2, -2) });
        } else if (raw.startsWith('`')) {
            tokens.push({ type: 'inlineCode', value: raw.slice(1, -1) });
        } else if (raw.startsWith('![')) {
            const image = raw.match(/^!\[([^\]]*)\]\(([^)\s]+)(?:\s+"(\d+)")?\)$/);

            if (image && isSafeImageSrc(image[2])) {
                tokens.push({
                    type: 'image',
                    value: image[1],
                    src: image[2],
                    width: image[3] === undefined ? undefined : Number(image[3]),
                });
            } else {
                tokens.push({ type: 'text', value: raw });
            }
        } else if (raw.startsWith('[')) {
            const link = raw.match(/^\[([^\]]+)\]\(([^)\s]+)\)$/);

            if (link && isSafeHref(link[2])) {
                tokens.push({ type: 'link', value: link[1], href: link[2] });
            } else {
                tokens.push({ type: 'text', value: raw });
            }
        } else {
            tokens.push({ type: 'emphasis', value: raw.slice(1, -1) });
        }

        rest = rest.slice(match.index + raw.length);
    }

    return tokens;
}

/** Only ordinary web links are followed; anything else stays plain text. */
export function isSafeHref(href: string): boolean {
    return /^https?:\/\//i.test(href) || /^mailto:/i.test(href);
}

/**
 * Tutor images come from the local download cache; lesson images are
 * attached course materials served by an access-checked route, or plain
 * https images an instructor linked deliberately.
 */
export function isSafeImageSrc(src: string): boolean {
    return (
        /^\/images\/tutor\/[a-z0-9._-]+$/i.test(src) ||
        /^\/course-materials\/\d+$/i.test(src) ||
        /^https:\/\//i.test(src)
    );
}

function isTableRow(line: string): boolean {
    const trimmed = line.trim();
    return trimmed.startsWith('|') && trimmed.endsWith('|') && trimmed.length > 2;
}

function isTableSeparator(line: string): boolean {
    return /^\|?[\s:|-]+\|?$/.test(line.trim()) && line.includes('-');
}

function splitTableRow(line: string): string[] {
    return line
        .trim()
        .replace(/^\||\|$/g, '')
        .split('|')
        .map((cell) => cell.trim());
}
