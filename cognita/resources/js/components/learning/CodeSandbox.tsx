import { ArrowsOut, Check, Code, Copy, Play, WarningCircle, X } from '@phosphor-icons/react';
import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { copyText, cn, focusableWithin } from '@/lib/utils';

interface CodeSandboxProps {
    language: string;
    code: string;
}

/** Languages the browser can run on its own, with no server involved. */
const RUNNABLE = new Set(['html', 'htm', 'css', 'js', 'javascript']);

const LANGUAGE_LABELS: Record<string, string> = {
    html: 'HTML',
    htm: 'HTML',
    css: 'CSS',
    js: 'JavaScript',
    javascript: 'JavaScript',
    php: 'PHP',
    python: 'Python',
    py: 'Python',
    sql: 'SQL',
    bash: 'Shell',
    sh: 'Shell',
    json: 'JSON',
    yaml: 'YAML',
    text: 'Code',
};

/**
 * A code block from a tutor answer.
 *
 * Runnable HTML, CSS, and JavaScript code is run in a sandboxed iframe.
 * Scripts are allowed in the iframe, but the iframe has no access to the
 * parent page. The source code can be shown or hidden, copied, and, for
 * runnable code, expanded to full screen.
 *
 * @param props - The code language and code text.
 * @param props.language - The language of the code block.
 * @param props.code - The code text to show and run.
 * @returns The code block panel.
 */
export default function CodeSandbox({ language, code }: CodeSandboxProps) {
    const key = effectiveLanguage(language.toLowerCase(), code);
    const runnable = RUNNABLE.has(key);
    const label = LANGUAGE_LABELS[key] ?? (key === '' ? 'Code' : key.toUpperCase());
    const incomplete = isIncompleteDocument(key, code);

    const [running, setRunning] = useState(runnable);
    const [copied, setCopied] = useState(false);
    const [showCode, setShowCode] = useState(!runnable);
    const [runs, setRuns] = useState(0);
    const [expanded, setExpanded] = useState(false);
    const shellRef = useRef<HTMLDivElement | null>(null);
    const exitRef = useRef<HTMLButtonElement | null>(null);

    useEffect(() => {
        if (!expanded) {
            return;
        }

        function onKey(event: KeyboardEvent): void {
            if (event.key === 'Escape') {
                setExpanded(false);

                return;
            }

            if (event.key !== 'Tab') {
                return;
            }

            const items = focusableWithin(shellRef.current);
            const first = items[0];
            const last = items[items.length - 1];

            if (first === undefined || last === undefined) {
                return;
            }

            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }

        function onMessage(event: MessageEvent): void {
            if (event.data?.cognitaDemoEscape === true) {
                setExpanded(false);
            }
        }

        const previousOverflow = document.body.style.overflow;

        document.body.style.overflow = 'hidden';
        document.addEventListener('keydown', onKey);
        window.addEventListener('message', onMessage);

        const frame = window.requestAnimationFrame(() => exitRef.current?.focus());

        return () => {
            window.cancelAnimationFrame(frame);
            document.body.style.overflow = previousOverflow;
            document.removeEventListener('keydown', onKey);
            window.removeEventListener('message', onMessage);
            window.requestAnimationFrame(() => exitRef.current?.focus());
        };
    }, [expanded]);

    async function copy(): Promise<void> {
        const ok = await copyText(code);

        setCopied(ok);

        if (ok) {
            window.setTimeout(() => setCopied(false), 1500);
        }
    }

    function run(): void {
        setRuns((current) => current + 1);
        setRunning(true);
    }

    const shell = (
        <div
            ref={shellRef}
            className={cn('demo-shell demo-in', expanded && 'demo-expanded')}
            role={expanded ? 'dialog' : undefined}
            aria-modal={expanded ? true : undefined}
            aria-label={expanded ? `${label} demo` : undefined}
            tabIndex={expanded ? -1 : undefined}
        >
            <div className="demo-bar">
                <div className="flex min-w-0 items-center gap-2">
                    <span className="flex shrink-0 items-center gap-1" aria-hidden="true">
                        <span className="demo-dot bg-[#f97066]" />
                        <span className="demo-dot bg-[#fdb022]" />
                        <span className="demo-dot bg-[#3ecf95]" />
                    </span>
                    <span className="demo-title truncate">
                        {runnable ? 'Live demo' : 'Code example'}
                    </span>
                    {runnable ? (
                        <span className="demo-live hidden shrink-0 sm:inline-flex">
                            <span className="demo-live-dot" aria-hidden="true" />
                            Interactive
                        </span>
                    ) : null}
                    <span className="demo-lang shrink-0">{label}</span>
                </div>

                <div className="flex shrink-0 items-center gap-0.5">
                    {runnable ? (
                        <button
                            type="button"
                            onClick={run}
                            className="demo-action"
                            title="Run the demo again"
                            aria-label="Run the demo again"
                        >
                            <Play size={11} weight="fill" aria-hidden="true" />
                        </button>
                    ) : null}
                    <button
                        type="button"
                        onClick={() => setShowCode((current) => !current)}
                        className="demo-action"
                        title={showCode ? 'Hide source' : 'Show source'}
                        aria-label={showCode ? 'Hide source' : 'Show source'}
                        aria-pressed={showCode}
                    >
                        <Code size={13} aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        onClick={() => void copy()}
                        className="demo-action"
                        title={copied ? 'Copied' : 'Copy code'}
                        aria-label={copied ? 'Copied' : 'Copy code'}
                    >
                        {copied ? (
                            <Check size={12} weight="bold" aria-hidden="true" />
                        ) : (
                            <Copy size={12} aria-hidden="true" />
                        )}
                    </button>
                    {runnable ? (
                        <button
                            ref={exitRef}
                            type="button"
                            onClick={() => setExpanded((current) => !current)}
                            className="demo-action"
                            title={expanded ? 'Close the full screen demo.' : 'Open the demo in full screen.'}
                            aria-label={expanded ? 'Close the full screen demo.' : 'Open the demo in full screen.'}
                            aria-expanded={expanded}
                        >
                            {expanded ? (
                                <X size={13} aria-hidden="true" />
                            ) : (
                                <ArrowsOut size={13} aria-hidden="true" />
                            )}
                        </button>
                    ) : null}
                </div>
            </div>

            {incomplete ? (
                <p className="demo-warning">
                    <WarningCircle size={12} aria-hidden="true" />
                    This demo was cut off before it finished. Ask the tutor to try again.
                </p>
            ) : null}

            {showCode ? (
                <pre className="demo-code">
                    <code>{code}</code>
                </pre>
            ) : null}

            {runnable && running ? (
                <div className="demo-stage">
                    <div className="demo-preview">
                        <iframe
                            key={runs}
                            title={`${label} interactive demo`}
                            sandbox="allow-scripts"
                            srcDoc={buildDocument(key, code)}
                            className={cn('w-full bg-white', expanded ? 'h-full' : showCode ? 'h-72' : 'h-96')}
                        />
                    </div>
                    <div className="demo-stage-foot">
                        <span>You can click, drag, and type inside the demo.</span>
                        <button
                            type="button"
                            onClick={() => {
                                setRunning(false);
                                setExpanded(false);
                            }}
                            className="demo-stage-close"
                            aria-label="Close the demo"
                        >
                            <X size={11} aria-hidden="true" />
                            Close
                        </button>
                    </div>
                </div>
            ) : runnable ? (
                <div className="demo-stage demo-stage-empty">
                    <button type="button" onClick={run} className="demo-open">
                        <Play size={12} weight="fill" aria-hidden="true" />
                        Open the interactive demo
                    </button>
                </div>
            ) : null}

            {!runnable ? (
                <p className="border-t border-line px-3 py-2 text-[11px] text-ink-soft">
                    Live previews run for HTML, CSS and JavaScript. Copy this code into your editor to run it.
                </p>
            ) : null}
        </div>
    );

    if (!expanded) {
        return shell;
    }

    return createPortal(
        <>
            <div
                className="fixed inset-0 z-[89] bg-ink/50 backdrop-blur-sm"
                aria-hidden="true"
                onClick={() => setExpanded(false)}
            />
            {shell}
        </>,
        document.body,
    );
}

function baseTag(): string {
    const href = typeof window === 'undefined' ? '/' : `${window.location.origin}/`;

    return `<base href="${href}">`;
}

function buildDocument(language: string, code: string): string {
    if (language === 'css') {
        return [
            `<!doctype html><html><head><meta charset="utf-8">${baseTag()}<style>`,
            'html,body{margin:0;min-height:100%;box-sizing:border-box}',
            'body{display:grid;place-items:center;padding:28px;background:#f6f8fb;color:#1d2939;font-family:ui-sans-serif,system-ui,sans-serif}',
            '.cognita-demo{width:100%;max-width:420px;padding:26px;border:1px solid #e7edf0;border-radius:16px;background:#fff;box-shadow:0 18px 40px -24px rgb(16 24 40 / .28)}',
            '.cognita-demo h1{margin:0 0 8px;font-size:24px;letter-spacing:-.02em}',
            '.cognita-demo p{margin:0 0 18px;color:#667085;line-height:1.6}',
            '.cognita-demo button{padding:9px 14px;border:0;border-radius:8px;background:#00b87c;color:#fff;font-weight:600;cursor:pointer}',
            '.cognita-kicker{margin:0 0 10px !important;font-size:11px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:#00b87c !important}',
            '</style><style>',
            code,
            '</style></head><body>',
            '<main class="cognita-demo">',
            '<p class="cognita-kicker">CSS preview</p>',
            '<h1>Styled by your code</h1>',
            '<p>This card picks up the CSS from the answer. Open the source, change a rule, then run it again.</p>',
            '<button type="button" onclick="this.textContent = \'Clicked!\'">Try me</button>',
            '</main>',
            DEMO_PARENT_BRIDGE,
            '</body></html>',
        ].join('\n');
    }

    if (language === 'js' || language === 'javascript') {
        return [
            `<!doctype html><html><head><meta charset="utf-8">${baseTag()}<style>`,
            'html,body{margin:0;min-height:100%;box-sizing:border-box}',
            'body{padding:16px;background:#0b1220;color:#dbe7f3;font:13px/1.65 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}',
            '#cognita-output{white-space:pre-wrap;word-break:break-word;margin:0}',
            '</style></head><body>',
            '<pre id="cognita-output"></pre>',
            '<script>',
            'const out = document.getElementById("cognita-output");',
            'const write = (...parts) => { out.textContent += parts.join(" ") + "\\n"; };',
            'console.log = write; console.info = write; console.warn = write; console.error = write;',
            'try {',
            code,
            '} catch (error) { write("Error: " + error.message); }',
            '</script>',
            DEMO_PARENT_BRIDGE,
            '</body></html>',
        ].join('\n');
    }

    return wrapHtml(code);
}

function effectiveLanguage(language: string, code: string): string {
    if (
        (language === 'js' || language === 'javascript') &&
        /<(?:!doctype\s+html|html[\s>]|head[\s>]|body[\s>])/i.test(code)
    ) {
        return 'html';
    }

    return language;
}

function isIncompleteDocument(language: string, code: string): boolean {
    if (language !== 'html' && language !== 'htm') {
        return false;
    }

    const unclosedScript = /<script[\s>]/i.test(code) && !/<\/script>/i.test(code);
    const unclosedStyle = /<style[\s>]/i.test(code) && !/<\/style>/i.test(code);
    const unclosedHtml = /<html[\s>]/i.test(code) && !/<\/html>/i.test(code);

    return unclosedScript || unclosedStyle || unclosedHtml;
}

function repairHtmlDocument(code: string): string {
    let repaired = code.trim();

    if (/<style[\s>]/i.test(repaired) && !/<\/style>/i.test(repaired)) {
        repaired += '\n</style>';
    }

    if (/<script[\s>]/i.test(repaired) && !/<\/script>/i.test(repaired)) {
        repaired += '\n</script>';
    }

    if (/<body[\s>]/i.test(repaired) && !/<\/body>/i.test(repaired)) {
        repaired += '\n</body>';
    }

    if (/<html[\s>]/i.test(repaired) && !/<\/html>/i.test(repaired)) {
        repaired += '\n</html>';
    }

    return repaired;
}

const DEMO_BASE_STYLES = [
    '*,*::before,*::after{box-sizing:border-box}',
    'html,body{margin:0;min-height:100%}',
    'body{font-family:ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;line-height:1.5;color:#1d2939;background:#f8fafc;-webkit-font-smoothing:antialiased}',
    'h1,h2,h3{margin:0 0 6px;letter-spacing:-.02em;line-height:1.2}',
    'h1{font-size:22px}h2{font-size:18px}h3{font-size:15px}',
    'p{margin:0 0 14px;color:#475467}',
    'button,input,select,textarea{font:inherit}',
    'button{cursor:pointer;padding:9px 15px;border:0;border-radius:10px;background:#00b87c;color:#fff;font-weight:600;box-shadow:0 1px 2px rgb(0 184 124/.3);transition:background .15s ease,transform .15s ease}',
    'button:hover{background:#009e6a}',
    'button:active{transform:translateY(1px)}',
    'input,select,textarea{padding:8px 10px;border:1px solid #d0d9df;border-radius:8px;background:#fff;color:#1d2939}',
    'input[type=range]{width:100%;padding:0;border:0;background:transparent;accent-color:#00b87c}',
    'label{font-size:13px;font-weight:600;color:#344054}',
    'canvas{max-width:100%;border-radius:12px}',
    'small,.muted{color:#667085}',
].join('');

const DEMO_UNSTYLED_LAYOUT = 'body{padding:24px}main,.demo{max-width:720px;margin:0 auto}';

/**
 * Script added to runnable demos. It notifies the parent page when Escape
 * is pressed inside the demo, so the expanded view can close.
 */
const DEMO_PARENT_BRIDGE = `<script>
document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
        try { parent.postMessage({ cognitaDemoEscape: true }, '*'); } catch (error) {}
    }
});
</script>`;

const DEMO_RUNTIME_WATCHDOG = `<script>
(function () {
    function report(message) {
        var target = document.body || document.documentElement;
        if (!target) {
            window.setTimeout(function () { report(message); }, 0);
            return;
        }
        var box = document.getElementById('__cognita_demo_error');
        if (!box) {
            box = document.createElement('div');
            box.id = '__cognita_demo_error';
            box.setAttribute('role', 'alert');
            box.style.cssText = 'position:fixed;left:12px;right:12px;bottom:12px;z-index:2147483647;padding:10px 13px;border-radius:10px;background:#2e1714;color:#ffb4ab;font:12px/1.55 ui-monospace,SFMono-Regular,Menlo,monospace;box-shadow:0 12px 30px rgba(0,0,0,.35);white-space:pre-wrap;pointer-events:none';
            target.appendChild(box);
        }
        box.textContent = 'Demo stopped: ' + message;
    }
    window.addEventListener('error', function (event) {
        report(event.message || 'the script hit an error.');
    });
    window.addEventListener('unhandledrejection', function (event) {
        var reason = event.reason;
        report(reason && reason.message ? reason.message : String(reason));
    });
})();
</script>`;

function injectBase(code: string, base: string): string {
    if (/<head[^>]*>/i.test(code)) {
        return code.replace(/<head[^>]*>/i, `$&<meta charset="utf-8">${baseTag()}${base}`);
    }

    if (/<style[\s>]/i.test(code)) {
        return code.replace(/<style[\s>]/i, `${baseTag()}${base}$&`);
    }

    if (/<html[^>]*>/i.test(code)) {
        return code.replace(/<html[^>]*>/i, `$&<head><meta charset="utf-8">${baseTag()}${base}</head>`);
    }

    return code;
}

function wrapHtml(source: string): string {
    const code = repairHtmlDocument(source);
    const hasOwnStyles = /<style[\s>]/i.test(code) || /style\s*=/i.test(code);
    const base = `<style>${DEMO_BASE_STYLES}${hasOwnStyles ? '' : DEMO_UNSTYLED_LAYOUT}</style>${DEMO_RUNTIME_WATCHDOG}${DEMO_PARENT_BRIDGE}`;

    if (/<\/html>/i.test(code) || /<html[\s>]/i.test(code)) {
        return injectBase(code, base);
    }

    if (/<body[\s>]/i.test(code)) {
        return `<!doctype html><html><head><meta charset="utf-8">${baseTag()}${base}</head>${code}</html>`;
    }

    return `<!doctype html><html><head><meta charset="utf-8">${baseTag()}${base}</head><body>${code}</body></html>`;
}
