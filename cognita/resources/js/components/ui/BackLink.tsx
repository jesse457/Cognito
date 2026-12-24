import type { AnchorHTMLAttributes, ReactNode } from 'react';
import { goBack } from '@/lib/navigation';

interface BackLinkProps extends Omit<AnchorHTMLAttributes<HTMLAnchorElement>, 'href'> {
    fallback: string;
    children: ReactNode;
}

/**
 * Renders a link that returns to the previous page, falling back to a default
 * route when there is no browser history to return to.
 *
 * @param props.fallback - The route to visit when browser history is empty.
 * @param props.children - The link content.
 * @returns The back link element.
 */
export default function BackLink({ fallback, children, onClick, ...props }: BackLinkProps) {
    return (
        <a
            {...props}
            href={fallback}
            onClick={(event) => {
                onClick?.(event);

                if (
                    event.defaultPrevented ||
                    event.button !== 0 ||
                    event.metaKey ||
                    event.ctrlKey ||
                    event.shiftKey ||
                    event.altKey
                ) {
                    return;
                }

                event.preventDefault();
                goBack(fallback);
            }}
        >
            {children}
        </a>
    );
}
