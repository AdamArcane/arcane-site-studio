import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { PublishedPage } from '@/published-page';
import { SiteFooter, SiteHeader } from './site-chrome';
import type { ChromeDesign, ChromeSettings } from './site-chrome';
import type { RenderDesign } from './theme';

const design: RenderDesign = {
    theme: {
        accent: '#702323',
        surface: '#ffffff',
        headingFont: 'serif',
        bodyFont: 'sans',
    },
    pageLinks: { '/': '/', '/about': '/about' },
    images: [],
};

/** Settings saved before the layout options existed. */
const original: ChromeSettings = {
    logoId: null,
    logoAlt: null,
    showNavigation: true,
    navigation: [],
    footerText: null,
    footerLinks: [],
    phone: null,
};

function chrome(settings: Partial<ChromeSettings> = {}): ChromeDesign {
    return {
        name: 'Studio North',
        settings: { ...original, ...settings },
        navigation: [
            { title: 'Home', url: '/', current: true },
            { title: 'About', url: '/about' },
        ],
    };
}

const header = (settings?: Partial<ChromeSettings>) =>
    renderToStaticMarkup(
        <SiteHeader
            chrome={chrome(settings)}
            design={design}
            editing={false}
        />,
    );
const footer = (settings?: Partial<ChromeSettings>) =>
    renderToStaticMarkup(
        <SiteFooter
            chrome={chrome(settings)}
            design={design}
            editing={false}
        />,
    );

describe('website header', () => {
    it('keeps the original layout and offers a menu for older settings', () => {
        const html = header();

        expect(html).toContain('data-layout="split"');
        expect(html).toContain('data-tone="page"');
        expect(html).not.toContain('data-sticky');
        expect(html).toContain('<summary aria-label="Menu">');
        expect(html).not.toContain('published-header-button');
    });

    it('adds a button and omits the menu when there are no links', () => {
        const html = header({
            showNavigation: false,
            headerButton: { label: 'Book now', url: '/about' },
        });

        expect(html).not.toContain('<details');
        expect(html).toContain(
            '<a class="published-header-button" href="/about">Book now</a>',
        );
    });

    it('drops links that lead nowhere', () => {
        const html = header({
            navigation: [{ label: 'Gone', url: '/missing' }],
            headerButton: { label: 'Also gone', url: '/missing' },
        });

        expect(html).not.toContain('Gone');
        expect(html).not.toContain('<details');
        expect(html).not.toContain('Also gone');
    });
});

describe('header visibility', () => {
    const logo = { logoId: 'logo-1', logoAlt: 'Studio North logo' };
    const withLogo: RenderDesign = {
        ...design,
        images: [
            {
                id: 'logo-1',
                name: 'logo.png',
                archived: false,
                url: '/logo.png',
            },
        ] as RenderDesign['images'],
    };
    const render = (
        settings: Partial<ChromeSettings>,
        editing = false,
        pageDesign = withLogo,
    ) =>
        renderToStaticMarkup(
            <SiteHeader
                chrome={chrome(settings)}
                design={pageDesign}
                editing={editing}
            />,
        );

    it('shows the header unless it is hidden', () => {
        expect(header()).toContain('<header');
        expect(header({ headerHidden: false })).toContain('<header');
    });

    it('leaves out the whole header, menu and button included', () => {
        const settings = {
            headerHidden: true,
            headerSticky: true,
            headerButton: { label: 'Book now', url: '/about' },
        };

        expect(header(settings)).toBe('');
        expect(render(settings, true)).toBe('');
    });

    it('keeps the footer when the header is hidden', () => {
        expect(footer({ headerHidden: true, footerCopyright: true })).toContain(
            'Studio North',
        );
    });

    it('shows the logo alone, naming the link for screen readers', () => {
        const html = render({ ...logo, headerTitleHidden: true });

        expect(html).toContain('src="/logo.png"');
        expect(html).toContain('alt=""');
        expect(html).not.toContain('Studio North logo');
        expect(html).toContain(
            '<span class="published-visually-hidden">Studio North</span>',
        );
        expect(html).toContain('<a href="/" class="published-brand">');
    });

    it('names the brand in the editor too, where it is not a link', () => {
        const html = render({ ...logo, headerTitleHidden: true }, true);

        expect(html).toContain('<span class="published-brand">');
        expect(html).toContain('published-visually-hidden">Studio North<');
    });

    it('keeps the title when there is no logo to stand in for it', () => {
        const html = header({ headerTitleHidden: true });

        expect(html).toContain('published-brand">Studio North</a>');
        expect(html).not.toContain('published-visually-hidden');
    });

    it('keeps the title in the footer columns', () => {
        const html = renderToStaticMarkup(
            <SiteFooter
                chrome={chrome({
                    ...logo,
                    headerTitleHidden: true,
                    footerLayout: 'columns',
                })}
                design={withLogo}
                editing={false}
            />,
        );

        expect(html).toContain('Studio North');
        expect(html).not.toContain('published-visually-hidden');
    });

    it('still lists links and the button beside a logo-only brand', () => {
        const html = render({
            ...logo,
            headerTitleHidden: true,
            headerButton: { label: 'Book now', url: '/about' },
        });

        expect(html).toContain('<summary aria-label="Menu">');
        expect(html).toContain('Book now');
    });
});

describe('website footer', () => {
    it('stays hidden until it has something to show', () => {
        expect(footer()).toBe('');
        expect(footer({ footerCopyright: true })).toContain(
            `© ${new Date().getUTCFullYear()} Studio North`,
        );
    });

    it('arranges the brand, links, and social profiles in columns', () => {
        const html = footer({
            footerLayout: 'columns',
            footerTone: 'dark',
            footerLinks: [{ label: 'About', url: '/about' }],
            socialLinks: [
                { label: 'Instagram', url: 'https://instagram.com/studio' },
            ],
        });

        expect(html).toContain('data-layout="columns" data-tone="dark"');
        expect(html).toContain('Studio North');
        expect(html).toContain('<a href="/about">About</a>');
        expect(html).toContain('aria-label="Instagram"');
    });
});

describe('page menu settings', () => {
    const placed: ChromeDesign['navigation'] = [
        { title: 'Home', url: '/' },
        { title: 'Thanks', url: '/about', header: false, footer: true },
    ];
    const render = (settings: ChromeSettings | null) =>
        renderToStaticMarkup(
            <>
                <SiteHeader
                    chrome={{ name: 'S', settings, navigation: placed }}
                    design={design}
                    editing={false}
                />
                <SiteFooter
                    chrome={{ name: 'S', settings, navigation: placed }}
                    design={design}
                    editing={false}
                />
            </>,
        );

    it('moves a page between menus, even before settings are saved', () => {
        const [header, footer] = render(null).split('<footer');

        expect(header).toContain('>Home</a>');
        expect(header).not.toContain('Thanks');
        expect(footer).toContain('<a href="/about">Thanks</a>');
    });

    it('leaves a typed list of footer links alone', () => {
        const html = render({
            ...original,
            footerLinks: [{ label: 'Privacy', url: 'https://example.com/' }],
        });

        expect(html).toContain('Privacy');
        expect(html).not.toContain('Thanks');
    });
});

describe('published page header', () => {
    const page = (settings: Partial<ChromeSettings>) =>
        renderToStaticMarkup(
            <PublishedPage
                page={{
                    document: { root: { props: {} }, content: [] },
                    design: { ...design, chrome: chrome(settings) },
                    badge: null,
                    source: null,
                }}
            />,
        );

    it('renders the header, or omits it when the owner hides it', () => {
        expect(page({})).toContain('published-header');
        expect(page({ headerHidden: true })).not.toContain('published-header');
    });
});
