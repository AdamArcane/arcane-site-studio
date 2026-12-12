import { Render } from '@puckeditor/core';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { builderConfig } from './components';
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
            <Render config={builderConfig()} data={document} />,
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
                    config={builderConfig()}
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

it('renders the shared design and resolves a managed image by id', () => {
    const id = '019b0000-0000-7000-8000-000000000001';
    const document: BuilderDocument = {
        root: { props: {} },
        content: [
            {
                type: 'ImageText',
                props: {
                    id: 'studio',
                    heading: 'Our studio',
                    body: null,
                    assetId: id,
                    alt: 'Ceramics on a shelf',
                },
            },
        ],
    };
    const config = builderConfig({
        siteId: 4,
        theme: {
            accent: '#214d42',
            surface: '#f8efe0',
            headingFont: 'sans',
            bodyFont: 'serif',
        },
        images: [
            {
                id,
                name: 'studio.webp',
                archived: true,
                url: `/sites/4/media/${id}`,
            },
        ],
    });

    const html = renderToStaticMarkup(
        <Render config={config} data={document} />,
    );

    expect(html).toContain('--site-accent:#214d42');
    expect(html).toContain('--site-heading-font:system-ui, sans-serif');
    expect(html).toContain(`src="/sites/4/media/${id}"`);
    expect(html).toContain('alt="Ceramics on a shelf"');
});
