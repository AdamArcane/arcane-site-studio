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

it('renders an image widget nested in columns and resolves page and phone links', () => {
    const design = {
        theme: {
            accent: '#702323',
            surface: '#ffffff',
            headingFont: 'serif',
            bodyFont: 'sans',
        },
        pageLinks: { '/about': '/sites/1/pages/2/preview' },
        images: [{ id: 'studio-image', url: '/protected/studio' }],
    } as const;
    const document: BuilderDocument = {
        root: { props: {} },
        content: [
            {
                type: 'Columns',
                props: {
                    id: 'columns',
                    width: 'equal',
                    left: [
                        {
                            type: 'Image',
                            props: {
                                id: 'photo',
                                assetId: 'studio-image',
                                alt: 'Studio shelves',
                                caption: null,
                            },
                        },
                    ],
                    right: [
                        {
                            type: 'ButtonGroup',
                            props: {
                                id: 'button',
                                items: [{ label: 'About', url: '/about' }],
                            },
                        },
                        {
                            type: 'ClickToCall',
                            props: {
                                id: 'phone',
                                label: 'Call',
                                phone: '+1 555-0100',
                            },
                        },
                    ],
                },
            },
        ],
    };

    const html = renderToStaticMarkup(
        <Render
            config={builderConfig({ ...design, images: [...design.images] })}
            data={document}
        />,
    );
    expect(html).toContain('src="/protected/studio"');
    expect(html).toContain('href="/sites/1/pages/2/preview"');
    expect(html).toContain('href="tel:+15550100"');
});

it('offers a supported video without loading an iframe until the visitor chooses to', () => {
    const renderVideo = (url: string) =>
        renderToStaticMarkup(
            <Render
                config={builderConfig()}
                data={{
                    root: { props: {} },
                    content: [
                        {
                            type: 'Video',
                            props: {
                                id: 'video',
                                heading: 'Studio tour',
                                body: null,
                                url,
                            },
                        },
                    ],
                }}
            />,
        );
    const valid = renderVideo('https://youtu.be/M7lc1UVf-VE');
    expect(valid).toContain('Load video');
    expect(valid).not.toContain('<iframe');
    expect(renderVideo('https://youtu.be.bad.test/M7lc1UVf-VE')).not.toContain(
        'Load video',
    );
});
