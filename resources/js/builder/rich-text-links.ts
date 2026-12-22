import { maskQueryPlaceholders } from './query-values';

const SECTION = '#section-[a-z0-9]+(?:-[a-z0-9]+)*';
const INTERNAL = new RegExp(
    `^(?:/(?:[a-z0-9]+(?:-[a-z0-9]+)*)?(?:${SECTION})?|${SECTION})$`,
);

/**
 * Whether a link may be stored in formatted text: an HTTPS link, a page path
 * such as /about, or a section anchor. Query placeholders may follow the host.
 * Keep in step with `BlockLinks::isLink`, which is what actually enforces it.
 */
export function isLinkTarget(url: string): boolean {
    if (url.length > 2048) {
        return false;
    }
    if (INTERNAL.test(url)) {
        return true;
    }
    let https = url;
    if (maskQueryPlaceholders(url) !== url) {
        if (!/^https:\/\/[^/?#{]+[/?#]/.test(url)) {
            return false;
        }
        https = maskQueryPlaceholders(url);
    }
    try {
        return new URL(https).protocol === 'https:' && !/\s/.test(https);
    } catch {
        return false;
    }
}

/** What a visitor types for a link: a bare domain is taken to be HTTPS. */
export function normalizeLinkInput(input: string): string {
    const value = input.trim();

    return /^[a-z0-9-]+(?:\.[a-z0-9-]+)+(?:[/?#]|$)/i.test(value)
        ? `https://${value}`
        : value;
}
