import { Render } from '@puckeditor/core';
import { renderToReadableStream, renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { appearanceGroups } from './appearance';
import { screensFor, toggleScreen } from './block-presentation';
import { OpenBlockInspector } from './block-placeholder';
import { builderConfig } from './components';
import type { BuilderDocument } from './components';
import { tintedBlockIds } from './theme';
import type { SiteTheme } from './theme';
import { SocialLinks } from './social-links';
import { prepareTextBodies, saveTextBodies } from './text-body';

it('marks unlinked social profiles only on the editor canvas', () => {
    const items = [
        { label: 'Instagram', url: null },
        { label: 'Facebook', url: 'https://facebook.com/example' },
    ];
    const editor = renderToStaticMarkup(
        <SocialLinks items={items} editing labelDisplay="hide" />,
    );
    const preview = renderToStaticMarkup(
        <SocialLinks items={items} editing={false} labelDisplay="hide" />,
    );

    expect(editor.match(/No link added/g)).toHaveLength(2);
    expect(editor).not.toContain('Connect a social profile');
    expect(preview).not.toContain('No link added');
    expect(preview).not.toContain('Instagram');
    expect(preview).toContain('Facebook');
});

describe('website rendering', () => {
    it('opens old text as literal rich text and keeps the stored plain body until edited', () => {
        const plain = 'A literal <strong>word</strong>\nA & B';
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
                                type: 'Text',
                                props: {
                                    id: 'text',
                                    heading: 'Copy',
                                    body: plain,
                                },
                            },
                        ],
                        right: [],
                    },
                },
            ],
        };

        const editable = prepareTextBodies(document);
        const columns = editable.content[0];
        if (
            columns.type !== 'Columns' ||
            columns.props.left[0].type !== 'Text'
        ) {
            throw new Error('Expected a Text widget');
        }
        const widget = columns.props.left[0];
        expect(widget.props.bodyHtml).toBe(
            '<p>A literal &lt;strong&gt;word&lt;/strong&gt;<br>A &amp; B</p>',
        );
        expect(saveTextBodies(editable)).toEqual(document);

        widget.props.bodyHtml = '<p>Updated &amp; unchanged formatting</p>';
        const plainEdit = saveTextBodies(editable).content[0];
        expect(plainEdit.props).toMatchObject({
            left: [{ props: { body: 'Updated & unchanged formatting' } }],
        });

        widget.props.bodyHtml = '<p><strong>Edited</strong></p>';
        expect(saveTextBodies(editable)).toMatchObject({
            content: [
                {
                    props: {
                        left: [
                            {
                                props: {
                                    body: null,
                                    bodyHtml: widget.props.bodyHtml,
                                },
                            },
                        ],
                    },
                },
            ],
        });
    });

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

    it('omits the rich text heading when it is empty', () => {
        const text = (heading: string | null) => ({
            root: { props: {} },
            content: [
                {
                    type: 'Text' as const,
                    props: { id: 'text', heading, body: 'Just words' },
                },
            ],
        });
        const html = (heading: string | null) =>
            renderToStaticMarkup(
                <Render config={builderConfig()} data={text(heading)} />,
            );

        expect(html('')).not.toContain('<h2');
        expect(html(null)).not.toContain('<h2');
        expect(html('')).toContain('Just words');
        expect(html('About')).toContain('<h2');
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
        expect(renderLink(section.props.linkUrl)).not.toContain('<svg');
    });

    it('renders CTA style variables and preserves the accessible button label', async () => {
        const stream = await renderToReadableStream(
            <Render
                config={builderConfig()}
                data={{
                    root: { props: {} },
                    content: [
                        {
                            type: 'CallToAction',
                            props: {
                                id: 'cta',
                                heading: 'Book a visit',
                                body: null,
                                linkLabel: 'Book now',
                                linkUrl: '#section-booking',
                                linkIcon: 'lucide:Calendar',
                                ctaStyle: {
                                    headingFont: 'mono',
                                    headingLineHeight: 140,
                                    bodyGap: 0,
                                    buttonBackground: '#ffffff',
                                    buttonHoverBackground: '#000000',
                                    iconDirection: 'column',
                                    iconSize: 30,
                                },
                            },
                        },
                    ],
                }}
            />,
        );
        await stream.allReady;
        const html = await new Response(stream).text();

        expect(html.replaceAll(/<!--.*?-->/g, '')).toMatch(
            /<a class="site-button" data-part="button" href="#section-booking">\s*<svg[^>]*class="lucide lucide-calendar"[^>]*aria-hidden="true"[^>]*>.*<\/svg><span>Book now<\/span><\/a>/,
        );
        expect(html).toContain('--cta-heading-font:ui-monospace, monospace');
        expect(html).toContain('--cta-heading-line-height:140%');
        expect(html).toContain('--cta-body-gap:0px');
        expect(html).toContain('--cta-button-color:#292325');
        expect(html).toContain('--cta-button-hover-color:#ffffff');
        expect(html).toContain('--cta-icon-direction:column');
        expect(html).toContain('--cta-icon-size:30px');
    });
});

it('renders content prompts only on the editing canvas', () => {
    const config = builderConfig();
    const blocks = Object.entries(config.components).filter(
        ([type]) => type !== 'Columns' && type !== 'SocialLinks',
    );
    const document = {
        root: { props: {} },
        content: blocks.map(([type, component]) => ({
            type,
            props: { ...component.defaultProps, id: type },
        })),
    } as BuilderDocument;

    for (const [type, component] of blocks) {
        const props = {
            ...component.defaultProps,
            id: type,
            puck: { isEditing: true },
        } as never;
        const markup = renderToStaticMarkup(
            <OpenBlockInspector.Provider value={() => {}}>
                {component.render(props)}
            </OpenBlockInspector.Provider>,
        );
        expect(markup, type).toContain('site-block-placeholder');
        expect(markup, type).toContain('Edit content');
    }

    expect(
        renderToStaticMarkup(<Render config={config} data={document} />),
    ).not.toContain('site-block-placeholder');
});

it('replaces an empty widget prompt when the owner enters its content', () => {
    const block = builderConfig().components.ClickToCall;
    const markup = renderToStaticMarkup(
        block.render({
            id: 'phone',
            label: 'Call the studio',
            phone: '+1 212 555 0123',
            puck: { isEditing: true },
        } as never),
    );

    expect(markup).toContain('Call the studio');
    expect(markup).not.toContain('Set a phone number');
});

it('offers block-specific appearance controls for every registered block', () => {
    for (const type of Object.keys(builderConfig().components)) {
        expect(appearanceGroups(type).length, type).toBeGreaterThan(0);
    }
    const layout = appearanceGroups('Columns').flatMap((group) =>
        group.fields.map((field) => field.key),
    );
    expect(layout).toEqual(['columnGap', 'columnStackGap', 'columnAlignment']);
});

it('renders block content and outer appearance as independent overrides', () => {
    const document: BuilderDocument = {
        root: { props: {} },
        content: [
            {
                type: 'Hero',
                props: {
                    id: 'hero',
                    heading: 'Studio North',
                    body: 'Learn to make pottery.',
                    presentation: {
                        container: { backgroundColor: '#ffffff', paddingX: 0 },
                    },
                    contentStyle: {
                        headingSize: 56,
                        bodyFont: 'mono',
                        bodyGap: 8,
                    },
                },
            },
        ],
    };
    const html = renderToStaticMarkup(
        <Render config={builderConfig()} data={document} />,
    );
    expect(html).toContain('data-content-style="Hero"');
    expect(html).toContain('--content-heading-size:56px');
    expect(html).toContain('--content-body-font:ui-monospace, monospace');
    expect(html).toContain('--block-padding-x:0px');
    expect(html).toContain('--block-foreground-color:#292325');
});

it('renders a custom background image with an overlay', () => {
    const document: BuilderDocument = {
        root: { props: {} },
        content: [
            {
                type: 'Hero',
                props: {
                    id: 'hero',
                    heading: 'Studio North',
                    body: null,
                    presentation: {
                        tone: 'custom',
                        container: {
                            backgroundImage: 'bg-1',
                            overlayColor: '#000000',
                            overlayOpacity: 40,
                        },
                    },
                },
            },
        ],
    };
    const design = {
        theme: {
            accent: '#214d42',
            surface: '#f8efe0',
            headingFont: 'sans',
            bodyFont: 'serif',
        },
        images: [
            {
                id: 'bg-1',
                name: 'studio.webp',
                archived: false,
                url: '/sites/4/media/bg-1',
            },
        ],
    } as const;
    const html = renderToStaticMarkup(
        <Render
            config={builderConfig(design as never, document)}
            data={document}
        />,
    );
    expect(html).toContain('data-background-image="true"');
    expect(html).toContain('data-background-overlay="true"');
    expect(html).toContain('--block-overlay-opacity:40%');
    expect(html).toContain('--block-background-image:url(');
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

it('prefills common social profiles and renders icons and labels only for configured links', () => {
    const config = builderConfig();
    const presets = config.components.SocialLinks.defaultProps?.items ?? [];
    expect(presets.map(({ label }) => label)).toEqual([
        'Instagram',
        'Facebook',
        'TikTok',
        'YouTube',
        'LinkedIn',
    ]);
    expect(presets.every(({ url }) => url === null)).toBe(true);

    const html = renderToStaticMarkup(
        <Render
            config={config}
            data={{
                root: { props: {} },
                content: [
                    {
                        type: 'SocialLinks',
                        props: {
                            id: 'social',
                            buttonStyle: 'brand',
                            buttonLayout: 'stack',
                            items: [
                                {
                                    label: 'Studio photos',
                                    url: 'https://www.instagram.com/studio',
                                },
                                {
                                    label: 'Community',
                                    url: 'https://instagram.com.example.test/studio',
                                },
                                {
                                    label: 'Custom profile',
                                    url: 'https://instagram.com/studio',
                                    icon: 'globe',
                                },
                                ...presets,
                            ],
                        },
                    },
                ],
            }}
        />,
    );

    expect(html).toContain('lucide-instagram');
    expect(html).toContain('lucide-link2');
    expect(html).toContain('lucide-globe');
    expect(html).toContain('data-button-style="brand"');
    expect(html).toContain('data-button-layout="stack"');
    expect(html).toContain('Studio photos');
    expect(html).toContain('Community');
    expect(html).not.toContain('Facebook');
});

it('renders icon-only social links with a shared shape, size, and colors while keeping accessible link names', () => {
    const html = renderToStaticMarkup(
        <Render
            config={builderConfig()}
            data={{
                root: { props: {} },
                content: [
                    {
                        type: 'SocialLinks',
                        props: {
                            id: 'social',
                            labelDisplay: 'hide',
                            iconShape: 'rounded',
                            iconSize: 'large',
                            iconColor: '#123abc',
                            iconBackground: '#f8ead2',
                            items: [
                                {
                                    label: 'Studio news',
                                    url: 'https://instagram.com/studio',
                                },
                                {
                                    label: 'Studio videos',
                                    url: 'https://youtube.com/@studio',
                                },
                            ],
                        },
                    },
                ],
            }}
        />,
    );

    expect(html).toContain('data-label-display="hide"');
    expect(html).toContain('data-icon-shape="rounded"');
    expect(html).toContain('--social-icon-size:24px');
    expect(html).toContain('--social-icon-color:#123abc');
    expect(html).toContain('--social-icon-fill:#f8ead2');
    expect(html).toContain('aria-label="Studio news"');
    expect(html).toContain('aria-label="Studio videos"');
    expect(html).not.toContain('>Studio news<');
});

it('uses a contrasting automatic icon on a black shape and preserves an explicit black icon', () => {
    const items = [
        { label: 'Studio news', url: 'https://instagram.com/studio' },
    ];
    const automatic = renderToStaticMarkup(
        <SocialLinks
            items={items}
            editing={false}
            iconShape="circle"
            iconBackground="#000000"
        />,
    );
    expect(automatic).toContain('--social-icon-fill:#000000');
    expect(automatic).toContain('--social-icon-color:#ffffff');

    const blackIcon = renderToStaticMarkup(
        <SocialLinks
            items={items}
            editing={false}
            iconShape="circle"
            iconSize={31}
            iconBackground="#ffffff"
            iconColor="#000000"
        />,
    );
    expect(blackIcon).toContain('--social-icon-color:#000000');
    expect(blackIcon).toContain('--social-icon-size:31px');
});

it('renders block presentation and anchor links and omits draft-only sections', () => {
    const document: BuilderDocument = {
        root: { props: {} },
        content: [
            {
                type: 'CallToAction',
                props: {
                    id: 'jump',
                    heading: 'Jump',
                    body: null,
                    linkLabel: 'Details',
                    linkUrl: '#section-info',
                },
            },
            {
                type: 'Text',
                props: {
                    id: 'info',
                    heading: 'Information',
                    body: null,
                    presentation: {
                        tone: 'accent',
                        alignment: 'center',
                        spacing: 'compact',
                        width: 'wide',
                        anchor: 'info',
                        visibility: 'mobile',
                    },
                },
            },
            {
                type: 'Hero',
                props: {
                    id: 'draft-only',
                    heading: 'Private copy',
                    body: null,
                    presentation: { visibility: 'hidden' },
                },
            },
        ],
    };

    const html = renderToStaticMarkup(
        <Render config={builderConfig()} data={document} />,
    );
    expect(html).toContain('id="section-info"');
    expect(html).toContain('href="#section-info"');
    expect(html).toContain('data-tone="accent"');
    expect(html).toContain('data-alignment="center"');
    expect(html).toContain('data-visibility="mobile"');
    expect(html).not.toContain('Private copy');
});

it('toggles devices independently and keeps the saved tablet-and-desktop setting compatible', () => {
    expect(screensFor('desktop')).toEqual(['desktop', 'tablet']);
    const tabletOnly = toggleScreen('desktop', 'desktop');
    expect(tabletOnly).toBe('tablet');
    const tabletAndPhone = toggleScreen(tabletOnly, 'mobile');
    expect(tabletAndPhone).toBe('mobile-tablet');
    expect(toggleScreen(tabletAndPhone, 'tablet')).toBe('mobile');
    expect(toggleScreen('mobile', 'mobile')).toBe('hidden');
    expect(toggleScreen('hidden', 'desktop')).toBe('desktop-only');
    expect(toggleScreen('desktop-only', 'mobile')).toBe('mobile-desktop');
    expect(toggleScreen('mobile-desktop', 'tablet')).toBe('all');
});

describe('section layouts and alternating backgrounds', () => {
    const theme: SiteTheme = {
        accent: '#2540d9',
        surface: '#ffffff',
        headingFont: 'inter',
        bodyFont: 'inter',
        rhythm: 'alternate',
    };
    const text = (id: string, presentation?: { tone: 'accent' }) => ({
        type: 'Text' as const,
        props: { id, heading: id, body: 'Body', bodyHtml: null, presentation },
    });
    const hero = {
        type: 'Hero' as const,
        props: { id: 'hero', heading: 'Hello', body: null },
    };

    it('tints every second content section and restarts after a hero', () => {
        const content = [
            hero,
            text('a'),
            text('b'),
            text('c'),
            hero,
            text('d'),
            text('e'),
        ];

        expect([...tintedBlockIds(content, theme)]).toEqual(['b', 'e']);
        expect(
            tintedBlockIds(content, { ...theme, rhythm: 'plain' }).size,
        ).toBe(0);
        expect(
            tintedBlockIds(content, { ...theme, rhythm: undefined }).size,
        ).toBe(0);
    });

    it('keeps an explicit background and still counts its position', () => {
        const content = [
            text('a'),
            text('b', { tone: 'accent' }),
            text('c'),
            text('d'),
        ];

        expect([...tintedBlockIds(content, theme)]).toEqual(['d']);
    });

    it('renders the tint, Services layouts, and Text layouts in a published page', () => {
        const document: BuilderDocument = {
            root: { props: {} },
            content: [
                text('a'),
                {
                    type: 'Services',
                    props: {
                        id: 'services',
                        heading: 'What we do',
                        body: null,
                        layout: 'icons',
                        items: [
                            {
                                title: 'Repairs',
                                body: 'Fast',
                                price: null,
                                url: null,
                                linkLabel: null,
                                assetId: null,
                                alt: null,
                            },
                        ],
                    },
                },
                {
                    type: 'Text',
                    props: {
                        id: 'c',
                        heading: 'c',
                        body: 'x',
                        bodyHtml: null,
                        layout: 'columns',
                    },
                },
            ],
        } as never;
        const html = renderToStaticMarkup(
            <Render
                config={builderConfig({ theme, images: [] }, document)}
                data={document}
            />,
        );

        expect(html).toContain('data-tone="tint"');
        expect(html.match(/data-tone="tint"/g)).toHaveLength(1);
        expect(html).toContain('data-layout="icons"');
        expect(html).toContain('site-offer-marker');
        expect(html).toContain('data-text-layout="columns"');
        expect(html).not.toContain('data-text-layout="default"');
    });
});

describe('custom CSS hooks', () => {
    const document: BuilderDocument = {
        root: { props: {} },
        content: [
            {
                type: 'Hero',
                props: {
                    id: 'hero',
                    heading: 'Hello',
                    body: null,
                    linkLabel: 'Go',
                    linkUrl: '#section-a',
                    presentation: { classes: 'highlight  big' },
                },
            },
            {
                type: 'Columns',
                props: {
                    id: 'columns',
                    width: 'equal',
                    left: [
                        {
                            type: 'ClickToCall',
                            props: {
                                id: 'call',
                                label: 'Call',
                                phone: '555 0100',
                            },
                        },
                    ],
                    right: [],
                },
            },
        ],
    };

    it('names each block and its parts, and prefixes owner classes', () => {
        const html = renderToStaticMarkup(
            <Render
                config={builderConfig(undefined, document)}
                data={document}
            />,
        );

        expect(html).toContain(
            'class="site-section site-hero custom-highlight custom-big" data-block="hero"',
        );
        expect(html).toContain('data-part="heading"');
        expect(html).toContain('data-part="button"');
        expect(html).toContain('data-block="columns"');
        expect(html).toContain('data-block="click-to-call"');
    });
});
