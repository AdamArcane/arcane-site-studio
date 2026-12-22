/**
 * Querystring variables in page content: {{query.name}} or {{query.name|fallback}}.
 *
 * Published pages are rendered on the server and cached, so they show each
 * fallback first. The browser then resolves values from the visitor's URL.
 * Keep the placeholder pattern in step with `BlockLinks::QUERY_PLACEHOLDER`.
 */
export type QueryValues = Record<string, string>;
type Mode = 'text' | 'html' | 'url';

const PLACEHOLDER =
    /\{\{\s*query\.([A-Za-z0-9_-]{1,40})(?:\|([^{}|<>]{0,80}))?\s*\}\}/g;
const MAX_VALUE_LENGTH = 200;
const URL_KEYS = new Set(['url', 'linkUrl', 'secondaryUrl']);

const escapeHtml = (text: string) =>
    text
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;');

/** The first value for each name in a querystring, trimmed and bounded. */
export function queryValues(search: string): QueryValues {
    const values: QueryValues = {};
    for (const [name, value] of new URLSearchParams(search)) {
        const clean = value.trim().slice(0, MAX_VALUE_LENGTH);
        if (clean && !(name in values)) {
            values[name] = clean;
        }
    }

    return values;
}

/** The text with each placeholder replaced, for checking what is around them. */
export function maskQueryPlaceholders(text: string, mask = 'x'): string {
    return text.replace(PLACEHOLDER, mask);
}

export function hasQueryPlaceholder(text: string): boolean {
    return text.includes('{{') && new RegExp(PLACEHOLDER).test(text);
}

/**
 * Visitor values are escaped for where they land: HTML for formatted bodies,
 * and encoded for links so a value can never change a link's destination.
 * A fallback is the author's own text and keeps the field's existing format.
 */
export function resolveQueryText(
    text: string,
    values: QueryValues,
    mode: Mode = 'text',
): string {
    return text.replace(
        PLACEHOLDER,
        (_match, name: string, fallback: string | undefined) => {
            const visitor = Object.hasOwn(values, name)
                ? values[name]
                : undefined;
            if (visitor === undefined) {
                const own = fallback?.trim() ?? '';

                return mode === 'url' ? encodeURIComponent(own) : own;
            }

            return mode === 'html'
                ? escapeHtml(visitor)
                : mode === 'url'
                  ? encodeURIComponent(visitor)
                  : visitor;
        },
    );
}

const ENTITIES: Record<string, string> = {
    '&amp;': '&',
    '&lt;': '<',
    '&gt;': '>',
    '&quot;': '"',
    '&#39;': "'",
};

/**
 * A link in formatted text is a URL, so its placeholders are encoded as one.
 * The editor stores the link's own text HTML-escaped, which is undone first.
 */
function resolveLinkTargets(html: string, values: QueryValues): string {
    return html.replace(
        /(<a href=")([^"<>]*)(")/g,
        (_match, open: string, href: string, close: string) =>
            open +
            resolveQueryText(
                href.replace(/&(?:amp|lt|gt|quot|#39);/g, (e) => ENTITIES[e]),
                values,
                'url',
            ).replaceAll('&', '&amp;') +
            close,
    );
}

/** Resolves placeholders in every string of a page, leaving other values as they are. */
export function resolveQueryDocument<T>(
    node: T,
    values: QueryValues,
    key?: string,
): T {
    if (typeof node === 'string') {
        if (!hasQueryPlaceholder(node)) {
            return node;
        }
        if (key === 'bodyHtml') {
            return resolveQueryText(
                resolveLinkTargets(node, values),
                values,
                'html',
            ) as T;
        }
        const mode: Mode = key && URL_KEYS.has(key) ? 'url' : 'text';

        return resolveQueryText(node, values, mode) as T;
    }
    if (Array.isArray(node)) {
        return node.map((item) => resolveQueryDocument(item, values, key)) as T;
    }
    if (node && typeof node === 'object') {
        return Object.fromEntries(
            Object.entries(node).map(([name, value]) => [
                name,
                resolveQueryDocument(value, values, name),
            ]),
        ) as T;
    }

    return node;
}
