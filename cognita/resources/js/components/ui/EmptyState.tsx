import type { ReactNode } from 'react';

/**
 * A message shown when a list or page has no content.
 *
 * @param props - Empty state text and the optional action.
 * @param props.title - The heading text shown in the empty state.
 * @param props.body - The supporting text shown under the heading.
 * @param props.action - Optional action shown under the body text, such as a button.
 * @returns The empty state element.
 */
export default function EmptyState({
    title,
    body,
    action,
}: {
    title: string;
    body: string;
    action?: ReactNode;
}) {
    return (
        <div className="empty">
            <p className="text-[13.5px] font-semibold text-ink">{title}</p>
            <p className="max-w-sm text-[13px] leading-relaxed text-ink-muted">{body}</p>
            {action ? <div className="mt-2.5">{action}</div> : null}
        </div>
    );
}
