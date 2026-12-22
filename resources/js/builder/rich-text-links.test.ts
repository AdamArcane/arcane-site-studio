import { describe, expect, it } from 'vitest';
import { isLinkTarget, normalizeLinkInput } from './rich-text-links';

describe('rich text links', () => {
    it('accepts HTTPS links, page paths, sections, and query values after the host', () => {
        for (const url of [
            'https://example.com',
            'https://example.com/a?b=1#c',
            '/',
            '/about',
            '/about#section-faq',
            '#section-faq',
            'https://example.com/join?ref={{query.ref|home}}',
        ]) {
            expect(isLinkTarget(url), url).toBe(true);
        }
    });

    it('rejects everything else', () => {
        for (const url of [
            '',
            'javascript:alert(1)',
            'http://example.com',
            '//outside.test',
            'mailto:a@b.co',
            '/About',
            'about',
            '#faq',
            'https://{{query.host}}.example.com/',
            'https://example.com{{query.path}}',
            'https://exa mple.com/',
            `https://example.com/${'a'.repeat(2048)}`,
        ]) {
            expect(isLinkTarget(url), url).toBe(false);
        }
    });

    it('treats a bare domain as HTTPS', () => {
        expect(normalizeLinkInput(' example.com/a ')).toBe(
            'https://example.com/a',
        );
        expect(normalizeLinkInput('/about')).toBe('/about');
        expect(normalizeLinkInput('http://example.com')).toBe(
            'http://example.com',
        );
    });
});
