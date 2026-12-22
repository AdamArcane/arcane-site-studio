import { Menu, X } from 'lucide-react';
import type { KeyboardEvent, MouseEvent } from 'react';
import { pageLink, phoneLink, SitePicture } from './block-fields';
import type { LinkItem } from './block-fields';
import { SocialLinks } from './social-links';
import type { RenderDesign } from './theme';

export type ChromeSettings = {
    logoId: string | null;
    logoAlt: string | null;
    showNavigation: boolean;
    navigation: LinkItem[];
    footerText: string | null;
    footerLinks: LinkItem[];
    phone: string | null;
    /** Missing values below keep the original header and footer. */
    headerLayout?: 'split' | 'centered' | 'middle';
    headerTone?: Tone;
    headerSticky?: boolean;
    /** Leaves the header out of every page. */
    headerHidden?: boolean;
    /** Shows only the logo; the name stays available to screen readers. */
    headerTitleHidden?: boolean;
    headerButton?: LinkItem | null;
    footerLayout?: 'simple' | 'centered' | 'columns';
    footerTone?: Tone;
    footerCopyright?: boolean;
    socialLinks?: LinkItem[];
};

type Tone = 'page' | 'accent' | 'dark';

export type ChromeDesign = {
    name: string;
    settings: ChromeSettings | null;
    navigation: {
        title: string;
        url: string;
        current?: boolean;
        /** Page settings: listed in the header menu unless false. */
        header?: boolean;
        footer?: boolean;
    }[];
};

function Brand({
    chrome,
    design,
    editing,
    hideTitle = false,
}: {
    chrome: ChromeDesign;
    design: RenderDesign;
    editing: boolean;
    hideTitle?: boolean;
}) {
    const settings = chrome.settings;
    const home = pageLink('/', design);
    // Without a logo the title is all there is, so it is never hidden.
    const titleHidden = hideTitle && Boolean(settings?.logoId);
    const content = (
        <>
            {settings?.logoId && (
                <SitePicture
                    assetId={settings.logoId}
                    // The hidden title already names the link.
                    alt={titleHidden ? '' : settings.logoAlt}
                    design={design}
                />
            )}
            {titleHidden ? (
                <span className="published-visually-hidden">{chrome.name}</span>
            ) : (
                chrome.name
            )}
        </>
    );

    return editing || !home ? (
        <span className="published-brand">{content}</span>
    ) : (
        <a href={home} className="published-brand">
            {content}
        </a>
    );
}

function closeMenu(header: HTMLElement) {
    header.querySelector('details')?.removeAttribute('open');
}

function closeOnEscape(event: KeyboardEvent<HTMLElement>) {
    const menu = event.currentTarget.querySelector('details');

    if (event.key === 'Escape' && menu?.open) {
        menu.open = false;
        menu.querySelector('summary')?.focus();
    }
}

/** A link to a section of the same page would otherwise leave the menu open. */
function closeOnFollow(event: MouseEvent<HTMLElement>) {
    if ((event.target as Element).closest('a')) {
        closeMenu(event.currentTarget);
    }
}

export function SiteHeader({
    chrome,
    design,
    editing,
}: {
    chrome: ChromeDesign;
    design: RenderDesign;
    editing: boolean;
}) {
    const settings = chrome.settings;

    if (settings?.headerHidden) {
        return null;
    }

    const layout = settings?.headerLayout ?? 'split';
    const currentUrl = chrome.navigation.find((item) => item.current)?.url;
    const links = !(settings?.showNavigation ?? true)
        ? []
        : settings?.navigation.length
          ? settings.navigation
                .map((link) => {
                    const url = pageLink(link.url, design);

                    return {
                        title: link.label,
                        url,
                        current: Boolean(currentUrl && url === currentUrl),
                    };
                })
                .filter((link) => editing || link.url)
          : chrome.navigation.length > 1
            ? chrome.navigation.filter((page) => page.header !== false)
            : [];
    const button = settings?.headerButton;
    const buttonUrl = button ? pageLink(button.url, design) : undefined;
    const showButton = Boolean(button?.label && (editing || buttonUrl));

    return (
        <header
            className="published-header"
            data-layout={layout}
            data-tone={settings?.headerTone ?? 'page'}
            data-sticky={settings?.headerSticky || undefined}
            onKeyDown={closeOnEscape}
            onClick={closeOnFollow}
        >
            <Brand
                chrome={chrome}
                design={design}
                editing={editing}
                hideTitle={settings?.headerTitleHidden}
            />
            {links.length > 0 && (
                <details className="published-menu">
                    <summary aria-label="Menu">
                        <Menu className="published-menu-open" aria-hidden />
                        <X className="published-menu-close" aria-hidden />
                    </summary>
                </details>
            )}
            <div className="published-header-panel">
                {links.length > 0 && (
                    <nav aria-label="Website pages">
                        {links.map((link, index) => (
                            <a
                                key={index}
                                href={editing ? undefined : link.url}
                                aria-current={link.current ? 'page' : undefined}
                            >
                                {link.title}
                            </a>
                        ))}
                    </nav>
                )}
                {(showButton || layout === 'middle') && (
                    <div className="published-header-action">
                        {showButton && (
                            <a
                                className="published-header-button"
                                href={editing ? undefined : buttonUrl}
                            >
                                {button?.label}
                            </a>
                        )}
                    </div>
                )}
            </div>
        </header>
    );
}

export function SiteFooter({
    chrome,
    design,
    editing,
}: {
    chrome: ChromeDesign;
    design: RenderDesign;
    editing: boolean;
}) {
    const settings = chrome.settings;
    const layout = settings?.footerLayout ?? 'simple';
    const social = settings?.socialLinks ?? [];

    // A typed list of footer links replaces the pages chosen in page settings.
    const items = settings?.footerLinks.length
        ? settings.footerLinks
        : chrome.navigation
              .filter((page) => page.footer)
              .map((page) => ({ label: page.title, url: page.url }));

    if (
        layout !== 'columns' &&
        !settings?.footerText &&
        !settings?.phone &&
        !items.length &&
        !social.length &&
        !settings?.footerCopyright
    ) {
        return null;
    }

    const text = settings?.footerText && <p>{settings.footerText}</p>;
    const phone =
        settings?.phone &&
        (editing ? (
            <span>{settings.phone}</span>
        ) : (
            <a href={phoneLink(settings.phone)}>{settings.phone}</a>
        ));
    const links = items.map((link, index) => {
        // Page addresses are already where the page is served.
        const href = settings?.footerLinks.length
            ? pageLink(link.url, design)
            : link.url;

        return editing ? (
            <span key={index}>{link.label}</span>
        ) : (
            href && (
                <a key={index} href={href}>
                    {link.label}
                </a>
            )
        );
    });
    const profiles = social.length > 0 && (
        // Inert in the editor, so choosing the canvas cannot leave the page.
        <div className="site-footer-social" inert={editing}>
            <SocialLinks
                items={social}
                labelDisplay="hide"
                design={design}
                editing={false}
            />
        </div>
    );

    return (
        <footer
            className="site-shared-footer"
            data-layout={layout}
            data-tone={settings?.footerTone ?? 'page'}
        >
            {layout === 'columns' ? (
                <div className="site-footer-columns">
                    <div>
                        <Brand
                            chrome={chrome}
                            design={design}
                            editing={editing}
                        />
                        {text}
                    </div>
                    {links.length > 0 && (
                        <nav aria-label="Footer links">{links}</nav>
                    )}
                    {(phone || profiles) && (
                        <div>
                            {phone}
                            {profiles}
                        </div>
                    )}
                </div>
            ) : (
                <>
                    {text}
                    {(phone || links.length > 0) && (
                        <nav aria-label="Footer links">
                            {phone}
                            {links}
                        </nav>
                    )}
                    {profiles}
                </>
            )}
            {settings?.footerCopyright && (
                // A cached server render can carry last year's date for a day.
                <small suppressHydrationWarning>
                    © {new Date().getUTCFullYear()} {chrome.name}
                </small>
            )}
        </footer>
    );
}
