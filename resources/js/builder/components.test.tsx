import { Render } from '@puckeditor/core';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { config } from './components';
import type { BuilderDocument } from './components';

describe('website rendering', () => {
    it('renders the saved section order and escapes plain text', () => {
        const document: BuilderDocument = {
            root: { props: {} },
            content: [
                {
                    type: 'Text',
                    props: { id: 'first', heading: '<script>', body: null },
                },
                {
                    type: 'Hero',
                    props: {
                        id: 'second',
                        heading: 'Studio North',
                        body: 'Welcome',
                    },
                },
            ],
        };

        const html = renderToStaticMarkup(
            <Render config={config} data={document} />,
        );

        expect(html).toContain('&lt;script&gt;');
        expect(html).not.toContain('<script>');
        expect(html.indexOf('&lt;script&gt;')).toBeLessThan(
            html.indexOf('Studio North'),
        );
    });

    it('renders an HTTPS button and omits unsafe link targets', () => {
        const section = {
            type: 'CallToAction' as const,
            props: {
                id: 'cta',
                heading: 'Contact',
                body: null,
                linkLabel: 'Visit',
                linkUrl: 'https://example.com/',
            },
        };
        const renderLink = (linkUrl: string) =>
            renderToStaticMarkup(
                <Render
                    config={config}
                    data={{
                        root: { props: {} },
                        content: [
                            {
                                ...section,
                                props: { ...section.props, linkUrl },
                            },
                        ],
                    }}
                />,
            );

        expect(renderLink(section.props.linkUrl)).toContain(
            'href="https://example.com/"',
        );
        expect(renderLink('javascript:alert(1)')).not.toContain('href=');
    });
});
