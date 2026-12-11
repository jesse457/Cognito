import type { ReactNode } from 'react';
import CodeSandbox from '@/components/learning/CodeSandbox';
import { parseInline, parseMarkdown, type InlineToken, type MarkdownBlock } from '@/lib/markdown';
import { cn } from '@/lib/utils';

interface MarkdownProps {
    source: string;
    className?: string;
    variant?: 'tutor' | 'lesson';
}

type CodeBlock = Extract<MarkdownBlock, { type: 'code' }>;

const COMBINABLE = new Set(['html', 'htm', 'css', 'js', 'javascript']);

const RAW_DEMO_TAG = /<(?:canvas|svg|script|style)[\s>]/i;
const RAW_DEMO_END = [
    /<\/script>/gi,
    /<\/html>/gi,
    /<\/body>/gi,
    /<\/svg>/gi,
    /<\/canvas>/gi,
    /<\/div>/gi,
];
const FENCE_LINE = /^\s{0,3}(`{3,}|~{3,})(.*)$/;
const RAW_DEMO_WRAPPER =
    /(?:<!doctype\s+html\s*>|<(?:html|head|body|main|section|article|figure|div)\b[^<>]*>)\s*$/i;

/**
 * Returns a start offset extended to include a wrapper element that opens
 * immediately before the match, such as a div element.
 *
 * @param source - The full text to search.
 * @param start - The offset where the match starts.
 * @returns The offset where the wrapper element starts, or the original start when there is no wrapper.
 */
function expandRawStart(source: string, start: number): number {
    let current = start;

    for (let guard = 0; guard < 20; guard += 1) {
        const match = RAW_DEMO_WRAPPER.exec(source.slice(0, current));

        if (match === null) {
            break;
        }

        const next = current - match[0].length;

        if (next >= current) {
            break;
        }

        current = next;
    }

    return current;
}

/**
 * The source range of one fenced code block.
 *
 * @property start - The offset where the fenced block starts.
 * @property end - The offset just after the fenced block ends.
 */
interface FenceRange {
    start: number;
    end: number;
}

/**
 * The parts of a source text split around a raw HTML demo.
 *
 * @property before - The text before the demo.
 * @property html - The raw HTML demo markup.
 * @property after - The text after the demo.
 */
interface RawDemo {
    before: string;
    html: string;
    after: string;
}

/**
 * Returns the source ranges of fenced code blocks.
 *
 * Raw demo markup inside fenced blocks can then be ignored.
 *
 * @param source - The Markdown source text.
 * @returns The start and end offsets of each fenced code block.
 */
function findFenceRanges(source: string): FenceRange[] {
    const ranges: FenceRange[] = [];
    let offset = 0;
    let open: { marker: string; length: number; start: number } | null = null;

    for (const line of source.split('\n')) {
        const lineEnd = Math.min(offset + line.length + 1, source.length);
        const match = FENCE_LINE.exec(line);

        if (open === null) {
            if (match !== null) {
                open = { marker: match[1][0], length: match[1].length, start: offset };
            }
        } else if (
            match !== null &&
            match[1][0] === open.marker &&
            match[1].length >= open.length &&
            match[2].trim() === ''
        ) {
            ranges.push({ start: open.start, end: lineEnd });
            open = null;
        }

        offset = lineEnd;
    }

    if (open !== null) {
        ranges.push({ start: open.start, end: source.length });
    }

    return ranges;
}

/**
 * Extracts an unfenced HTML demo from a model answer.
 *
 * When a model returns a demo as raw HTML without a code fence, Markdown
 * would show the markup as plain text. The HTML is therefore returned
 * separately, with the text before and after it, so it can be rendered as a
 * code block.
 *
 * @param source - The Markdown source text.
 * @returns The text before the demo, the demo HTML, and the text after it, or null when there is no raw demo.
 */
function extractRawDemo(source: string): RawDemo | null {
    const fences = findFenceRanges(source);
    let searchFrom = 0;

    while (searchFrom < source.length) {
        const offset = source.slice(searchFrom).search(RAW_DEMO_TAG);

        if (offset === -1) {
            return null;
        }

        const start = expandRawStart(source, searchFrom + offset);
        const enclosing = fences.find((range) => start >= range.start && start < range.end);

        if (enclosing !== undefined) {
            searchFrom = enclosing.end;
            continue;
        }

        const nextFence = fences.find((range) => range.start > start);
        const limit = nextFence?.start ?? source.length;
        let end = -1;

        for (const pattern of RAW_DEMO_END) {
            pattern.lastIndex = 0;
            let match: RegExpExecArray | null;

            while ((match = pattern.exec(source)) !== null && match.index < limit) {
                end = Math.max(end, match.index + match[0].length);
            }
        }

        if (end <= start) {
            return null;
        }

        return {
            before: source.slice(0, start).trim(),
            html: source.slice(start, end).trim(),
            after: source.slice(end).trim(),
        };
    }

    return null;
}

/**
 * Returns true when a raw HTML fragment duplicates a fenced HTML code block.
 *
 * @param html - The raw HTML fragment to check.
 * @param blocks - The parsed Markdown blocks to check against.
 * @returns True when the fragment is a copy of a fenced HTML demo in the blocks.
 */
function isDuplicateFragment(html: string, blocks: MarkdownBlock[]): boolean {
    const fenced = blocks.find(
        (block): block is CodeBlock =>
            block.type === 'code' && ['html', 'htm'].includes(block.language.toLowerCase()),
    );

    if (fenced === undefined) {
        return false;
    }

    const ids = [...html.matchAll(/\bid\s*=\s*["']([^"']+)["']/gi)].map((match) => match[1]);

    if (ids.length > 0) {
        return ids.every(
            (id) => fenced.code.includes(`id="${id}"`) || fenced.code.includes(`id='${id}'`),
        );
    }

    const normalize = (value: string): string => value.replace(/\s+/g, ' ').trim();

    return normalize(fenced.code).includes(normalize(html));
}

function parseAnswer(source: string): MarkdownBlock[] {
    const raw = extractRawDemo(source);

    if (raw === null) {
        return parseMarkdown(source);
    }

    const before = parseMarkdown(raw.before);
    const after = parseMarkdown(raw.after);
    const duplicate = isDuplicateFragment(raw.html, [...before, ...after]);
    const rawBlock: MarkdownBlock = { type: 'code', language: 'html', code: raw.html };

    return [...before, ...(duplicate ? [] : [rawBlock]), ...after];
}

/**
 * Combines consecutive runnable code blocks into one HTML document.
 *
 * A demo is often returned as separate HTML, CSS, and JavaScript fences.
 * Rendering those fences separately would leave the JavaScript without a
 * document to run in, so the fences are combined before rendering.
 *
 * @param blocks - The parsed Markdown blocks.
 * @returns The Markdown blocks with consecutive runnable code blocks combined.
 */
function combineCodeBlocks(blocks: MarkdownBlock[]): MarkdownBlock[] {
    const combined: MarkdownBlock[] = [];
    let index = 0;

    while (index < blocks.length) {
        const block = blocks[index];

        if (block.type !== 'code') {
            combined.push(block);
            index += 1;
            continue;
        }

        const group: CodeBlock[] = [block];
        let next = index + 1;

        while (next < blocks.length && blocks[next].type === 'code') {
            group.push(blocks[next] as CodeBlock);
            next += 1;
        }

        const htmlCount = group.filter((item) =>
            ['html', 'htm'].includes(item.language.toLowerCase()),
        ).length;

        const mergeable =
            group.length > 1 &&
            htmlCount === 1 &&
            group.every((item) => COMBINABLE.has(item.language.toLowerCase()));

        if (mergeable) {
            const merged = mergeDemo(group);

            if (merged !== null) {
                combined.push(merged);
            } else {
                combined.push(...group);
            }
        } else {
            combined.push(...group);
        }

        index = next;
    }

    return combined;
}

function mergeDemo(group: CodeBlock[]): CodeBlock | null {
    const html = group.find((block) => ['html', 'htm'].includes(block.language.toLowerCase()));

    if (html === undefined) {
        return null;
    }

    const styles = group
        .filter((block) => block.language.toLowerCase() === 'css')
        .map((block) => block.code)
        .join('\n\n');

    const scripts = group
        .filter((block) => ['js', 'javascript'].includes(block.language.toLowerCase()))
        .map((block) => block.code)
        .join('\n\n');

    let document = html.code;

    if (styles !== '') {
        const style = `<style>\n${styles}\n</style>`;

        document = /<\/head>/i.test(document)
            ? document.replace(/<\/head>/i, `${style}</head>`)
            : document.replace(/<html[^>]*>/i, `$&<head>${style}</head>`);
    }

    if (scripts !== '') {
        const script = `<script>\n${scripts}\n</script>`;

        document = /<\/body>/i.test(document)
            ? document.replace(/<\/body>/i, `${script}</body>`)
            : /<\/html>/i.test(document)
              ? document.replace(/<\/html>/i, `${script}</html>`)
              : `${document}${script}`;
    }

    return { type: 'code', language: 'html', code: document };
}

/**
 * Renders Markdown source as formatted content.
 *
 * Headings, lists, quotes, tables, and code blocks are supported. Runnable
 * code blocks are shown with the code sandbox.
 *
 * @param props - Markdown source and display variant.
 * @param props.source - The Markdown source text to render.
 * @param props.className - Optional extra classes for the wrapper.
 * @param props.variant - The display size. The lesson variant is for authored course content at reading size. The tutor variant, which is the default, is for chat answers.
 * @returns The rendered Markdown element.
 */
export default function Markdown({ source, className, variant = 'tutor' }: MarkdownProps) {
    const blocks = combineCodeBlocks(parseAnswer(source));
    const lesson = variant === 'lesson';

    return (
        <div className={cn('flex flex-col', lesson ? 'gap-5' : 'gap-3', className)}>
            {blocks.map((block, index) => (
                <Block key={index} block={block} lesson={lesson} />
            ))}
        </div>
    );
}

function Block({ block, lesson = false }: { block: MarkdownBlock; lesson?: boolean }) {
    switch (block.type) {
        case 'heading': {
            if (lesson) {
                const sizes = {
                    1: 'text-[26px] font-bold tracking-[-0.02em] border-b border-line pb-3',
                    2: 'text-[20px] font-semibold tracking-[-0.01em]',
                    3: 'text-[17px] font-semibold',
                    4: 'text-[15.5px] font-semibold',
                    5: 'text-[15px] font-semibold',
                    6: 'text-[14px] font-semibold text-ink-muted',
                } as const;

                return (
                    <p className={cn('mt-4 leading-snug text-ink first:mt-0', sizes[block.level])}>
                        {inline(block.text, true)}
                    </p>
                );
            }

            const sizes = {
                1: 'text-[16px]',
                2: 'text-[15px]',
                3: 'text-[14px]',
                4: 'text-[13.5px]',
                5: 'text-[13.5px]',
                6: 'text-[13.5px]',
            } as const;

            return (
                <p className={cn('mt-1 font-semibold text-ink first:mt-0', sizes[block.level])}>
                    {inline(block.text)}
                </p>
            );
        }

        case 'list': {
            const items = block.items.map((item, index) => (
                <li
                    key={index}
                    className={lesson ? 'text-[16px] leading-[1.7] text-ink' : 'text-[13.5px] leading-relaxed text-ink'}
                >
                    {inline(item, lesson)}
                </li>
            ));

            return block.ordered ? (
                <ol className={cn('ml-5 flex list-decimal flex-col marker:font-semibold marker:text-brand', lesson ? 'gap-2.5' : 'gap-1.5')}>
                    {items}
                </ol>
            ) : (
                <ul className={cn('ml-5 flex list-disc flex-col marker:text-brand', lesson ? 'gap-2.5' : 'gap-1.5')}>
                    {items}
                </ul>
            );
        }

        case 'table':
            return (
                <div className="overflow-x-auto rounded-xl border border-line">
                    <table className="w-full border-collapse text-left">
                        <thead>
                            <tr className="bg-surface-sunken/70">
                                {block.header.map((cell, cellIndex) => (
                                    <th
                                        key={cellIndex}
                                        className={cn(
                                            'border-b border-line px-3.5 py-2.5 font-semibold text-ink',
                                            lesson ? 'text-[13.5px]' : 'text-[12.5px]',
                                        )}
                                    >
                                        {inline(cell, lesson)}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {block.rows.map((row, rowIndex) => (
                                <tr key={rowIndex} className={cn(rowIndex % 2 === 1 && 'bg-surface-sunken/40')}>
                                    {row.map((cell, cellIndex) => (
                                        <td
                                            key={cellIndex}
                                            className={cn(
                                                'border-b border-line/60 px-3.5 py-2.5 align-top text-ink',
                                                lesson ? 'text-[15px] leading-relaxed' : 'text-[13px]',
                                            )}
                                        >
                                            {inline(cell, lesson)}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            );

        case 'code': {
            const runnable = ['html', 'htm', 'css', 'js', 'javascript'].includes(
                block.language.toLowerCase(),
            );

            if (!lesson || runnable) {
                return <CodeSandbox language={block.language} code={block.code} />;
            }

            return (
                <pre className="overflow-x-auto rounded-xl border border-line bg-surface-sunken/60 p-4 font-mono text-[13.5px] leading-relaxed text-ink">
                    <code>{block.code}</code>
                </pre>
            );
        }

        case 'quote':
            return lesson ? (
                <blockquote className="rounded-r-xl border-l-4 border-brand bg-brand-soft/50 px-4 py-3 text-[15.5px] leading-relaxed text-ink">
                    {inline(block.text, true)}
                </blockquote>
            ) : (
                <blockquote className="border-l-2 border-brand/50 pl-3 text-[13.5px] italic leading-relaxed text-ink-muted">
                    {inline(block.text)}
                </blockquote>
            );

        case 'divider':
            return <hr className="my-1 border-line" />;

        default:
            return (
                <p className={lesson ? 'text-[16px] leading-[1.75] text-ink' : 'text-[13.5px] leading-relaxed text-ink'}>
                    {inline(block.text, lesson)}
                </p>
            );
    }
}

/**
 * Returns the React nodes for the inline Markdown in one line of text.
 *
 * @param text - The line of text to render.
 * @param lesson - Whether the text is lesson content. Images are sized differently for lesson content.
 * @returns The inline Markdown nodes for the line.
 */
function inline(text: string, lesson = false): ReactNode {
    return parseInline(text).map((token: InlineToken, index: number) => {
        switch (token.type) {
            case 'strong':
                return (
                    <strong key={index} className="font-semibold text-ink">
                        {token.value}
                    </strong>
                );

            case 'emphasis':
                return <em key={index}>{token.value}</em>;

            case 'inlineCode':
                return (
                    <code
                        key={index}
                        className="rounded bg-surface-sunken px-1 py-0.5 font-mono text-[12.5px] text-ink"
                    >
                        {token.value}
                    </code>
                );

            case 'link':
                return (
                    <a
                        key={index}
                        href={token.href}
                        target="_blank"
                        rel="noreferrer noopener"
                        className="font-medium text-brand underline underline-offset-2"
                    >
                        {token.value}
                    </a>
                );

            case 'image':
                return lesson ? (
                    <img
                        key={index}
                        src={token.src}
                        alt={token.value}
                        loading="lazy"
                        decoding="async"
                        style={token.width === undefined ? undefined : { width: token.width }}
                        className="mx-auto my-2 max-h-[420px] w-auto max-w-full rounded-xl border border-line bg-surface-sunken/40 object-contain"
                    />
                ) : (
                    <img
                        key={index}
                        src={token.src}
                        alt={token.value}
                        loading="lazy"
                        decoding="async"
                        className="my-2 max-h-72 w-full rounded-xl border border-line object-cover"
                    />
                );

            default:
                return <span key={index}>{token.value}</span>;
        }
    });
}
