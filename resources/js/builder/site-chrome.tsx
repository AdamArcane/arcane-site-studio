import { pageLink, phoneLink, SitePicture } from './block-fields';
import type { LinkItem } from './block-fields';
import type { RenderDesign } from './theme';

export type ChromeSettings = {
    logoId: string | null;
    logoAlt: string | null;
    showNavigation: boolean;
    navigation: LinkItem[];
    footerText: string | null;
    footerLinks: LinkItem[];
    phone: string | null;
};

export type ChromeDesign = {
    name: string;
    settings: ChromeSettings | null;
    navigation: { title: string; url: string; current?: boolean }[];
};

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
    const logo = settings?.logoId && (
        <SitePicture
            assetId={settings.logoId}
            alt={settings.logoAlt}
            design={design}
        />
    );
    const home = pageLink('/', design);
    const currentUrl = chrome.navigation.find((item) => item.current)?.url;
    const links = settings?.navigation.length
        ? settings.navigation.map((link) => ({
              title: link.label,
              url: pageLink(link.url, design),
              current: Boolean(
                  currentUrl && pageLink(link.url, design) === currentUrl,
              ),
          }))
        : chrome.navigation.length > 1
          ? chrome.navigation
          : [];

    return (
        <header className="published-header">
            {editing || !home ? (
                <span className="published-brand">
                    {logo}
                    {chrome.name}
                </span>
            ) : (
                <a href={home} className="published-brand">
                    {logo}
                    {chrome.name}
                </a>
            )}
            {(settings?.showNavigation ?? true) && links.length > 0 && (
                <nav aria-label="Website pages">
                    {links.map((link, index) =>
                        editing ? (
                            <span key={index}>{link.title}</span>
                        ) : (
                            link.url && (
                                <a
                                    key={index}
                                    href={link.url}
                                    aria-current={
                                        link.current ? 'page' : undefined
                                    }
                                >
                                    {link.title}
                                </a>
                            )
                        ),
                    )}
                </nav>
            )}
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
    if (
        !settings ||
        (!settings.footerText &&
            !settings.phone &&
            !settings.footerLinks.length)
    ) {
        return null;
    }

    return (
        <footer className="site-shared-footer">
            {settings.footerText && <p>{settings.footerText}</p>}
            <nav aria-label="Footer links">
                {settings.phone &&
                    (editing ? (
                        <span>{settings.phone}</span>
                    ) : (
                        <a href={phoneLink(settings.phone)}>{settings.phone}</a>
                    ))}
                {settings.footerLinks.map((link, index) => {
                    const href = pageLink(link.url, design);
                    return editing ? (
                        <span key={index}>{link.label}</span>
                    ) : (
                        href && (
                            <a key={index} href={href}>
                                {link.label}
                            </a>
                        )
                    );
                })}
            </nav>
        </footer>
    );
}
