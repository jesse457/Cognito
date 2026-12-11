/**
 * Converts a YouTube or Vimeo video URL to an embed URL.
 *
 * URLs from other hosts return null so that they are not embedded in a page.
 *
 * @param url - The video URL to convert, or null.
 * @returns The embed URL, or null when the URL is empty, invalid, or from an unsupported host.
 */
export function embedUrl(url: string | null): string | null {
    if (url === null || url.trim() === '') {
        return null;
    }

    try {
        const parsed = new URL(url);
        const host = parsed.hostname.replace(/^www\./, '');

        if (host === 'youtube.com' || host === 'm.youtube.com') {
            const id = parsed.searchParams.get('v');
            return id ? `https://www.youtube.com/embed/${id}` : null;
        }

        if (host === 'youtu.be') {
            const id = parsed.pathname.slice(1);
            return id ? `https://www.youtube.com/embed/${id}` : null;
        }

        if (host === 'vimeo.com' || host === 'player.vimeo.com') {
            const id = parsed.pathname.split('/').filter(Boolean).pop();
            return id ? `https://player.vimeo.com/video/${id}` : null;
        }

        return null;
    } catch {
        return null;
    }
}
