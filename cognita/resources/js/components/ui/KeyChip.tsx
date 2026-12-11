import { Check, Copy } from '@phosphor-icons/react';
import { useState } from 'react';
import { copyText } from '@/lib/utils';

/**
 * Shows a class key with a button to copy it.
 *
 * The key is shown in monospace type. Instructors read the key aloud and
 * students type the key, so the key is shown on its own. The button copies
 * the key to the clipboard.
 *
 * @param props - The class key and display size.
 * @param props.code - The class key code to show and copy.
 * @param props.compact - Whether to show the key at a smaller size. Defaults to false.
 * @returns The class key element with a copy button.
 */
export default function KeyChip({ code, compact = false }: { code: string; compact?: boolean }) {
    const [copied, setCopied] = useState(false);

    async function copy(): Promise<void> {
        const ok = await copyText(code);

        if (!ok) {
            return;
        }

        setCopied(true);
        window.setTimeout(() => setCopied(false), 1600);
    }

    return (
        <span className="inline-flex items-center gap-1.5">
            <span className={compact ? 'key-chip py-1 text-[13px]' : 'key-chip'}>{code}</span>
            <button
                type="button"
                onClick={() => void copy()}
                className="btn btn-quiet btn-icon btn-sm text-ink-muted"
                aria-label={copied ? 'Class key copied' : `Copy class key ${code}`}
                title="Copy class key"
            >
                {copied ? <Check size={16} weight="bold" aria-hidden="true" /> : <Copy size={16} aria-hidden="true" />}
            </button>
        </span>
    );
}
