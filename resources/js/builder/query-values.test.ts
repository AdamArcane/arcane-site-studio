import { describe, expect, it } from 'vitest';
import {
    queryValues,
    resolveQueryDocument,
    resolveQueryText,
} from './query-values';

describe('query values', () => {
    it('reads the first non-empty value for each name', () => {
        expect(queryValues('?name=Sam&name=Al&empty=&ref=%20x%20')).toEqual({
            name: 'Sam',
            ref: 'x',
        });
        expect(queryValues('?a=' + 'z'.repeat(300)).a).toHaveLength(200);
    });

    it('uses the value, then the fallback, then nothing', () => {
        const text = 'Hi {{query.name|there}}!';
        expect(resolveQueryText(text, { name: 'Sam' })).toBe('Hi Sam!');
        expect(resolveQueryText(text, {})).toBe('Hi there!');
        expect(resolveQueryText('Hi {{ query.name }}!', {})).toBe('Hi !');
        expect(resolveQueryText('{{query.toString}}', {})).toBe('');
    });

    it('escapes visitor values for formatted text and links', () => {
        const hostile = '<img src=x onerror=alert(1)>&"';
        expect(
            resolveQueryText('<p>{{query.a}}</p>', { a: hostile }, 'html'),
        ).toBe('<p>&lt;img src=x onerror=alert(1)&gt;&amp;&quot;</p>');
        expect(
            resolveQueryText(
                'https://example.com/?r={{query.r|a b}}',
                { r: 'x&y=1#z' },
                'url',
            ),
        ).toBe('https://example.com/?r=x%26y%3D1%23z');
        expect(
            resolveQueryText(
                'https://example.com/?r={{query.r|a b}}',
                {},
                'url',
            ),
        ).toBe('https://example.com/?r=a%20b');
    });

    it('resolves strings by field and leaves everything else alone', () => {
        const document = {
            content: [
                {
                    type: 'Cta',
                    props: {
                        title: 'Hello {{query.name|friend}}',
                        bodyHtml: '<p>{{query.name}}</p>',
                        linkUrl: 'https://example.com/?n={{query.name}}',
                        count: 3,
                        none: null,
                    },
                },
            ],
        };
        const resolved = resolveQueryDocument(document, { name: 'A&B' });

        expect(resolved.content[0].props).toEqual({
            title: 'Hello A&B',
            bodyHtml: '<p>A&amp;B</p>',
            linkUrl: 'https://example.com/?n=A%26B',
            count: 3,
            none: null,
        });
        expect(document.content[0].props.title).toContain('{{query.name');
    });

    it('encodes placeholders in links inside formatted text', () => {
        const html =
            '<p><a href="https://example.com/?a=1&amp;r={{query.r|a &amp; b}}">Go {{query.r}}</a></p>';
        const resolve = (values: Record<string, string>) =>
            resolveQueryDocument({ bodyHtml: html }, values).bodyHtml;

        expect(resolve({ r: 'x"><b>&y' })).toBe(
            '<p><a href="https://example.com/?a=1&amp;r=x%22%3E%3Cb%3E%26y">Go x&quot;&gt;&lt;b&gt;&amp;y</a></p>',
        );
        expect(resolve({})).toBe(
            '<p><a href="https://example.com/?a=1&amp;r=a%20%26%20b">Go </a></p>',
        );
    });
});
