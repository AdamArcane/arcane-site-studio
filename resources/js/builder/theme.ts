import type { CSSProperties } from 'react';
import type { ContactTarget } from './contact-form';
import type { ChromeDesign } from './site-chrome';

export const fonts = {
    serif: { label: 'Serif', family: 'Georgia, serif' },
    sans: { label: 'Sans serif', family: 'system-ui, sans-serif' },
    mono: { label: 'Monospace', family: 'ui-monospace, monospace' },
};

export type SiteTheme = {
    accent: string;
    surface: string;
    headingFont: keyof typeof fonts;
    bodyFont: keyof typeof fonts;
};

export type SiteImage = {
    id: string;
    name?: string;
    archived?: boolean;
    url: string;
};

export type RenderDesign = {
    theme: SiteTheme;
    contact?: ContactTarget;
    confirmationsNeedPlus?: boolean;
    pageLinks?: Record<string, string>;
    chrome?: ChromeDesign | null;
    images: SiteImage[];
};

export type SiteDesign = RenderDesign & { siteId: number };

function luminance(hex: string) {
    const channels = [1, 3, 5].map((position) => {
        const channel =
            Number.parseInt(hex.slice(position, position + 2), 16) / 255;
        return channel <= 0.04045
            ? channel / 12.92
            : ((channel + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
}

export function textColor(background: string) {
    const light = luminance(background);
    const dark = luminance('#292325');
    const whiteContrast = 1.05 / (light + 0.05);
    const darkContrast = (light + 0.05) / (dark + 0.05);

    if (darkContrast >= Math.max(4.5, whiteContrast)) {
        return '#292325';
    }

    return whiteContrast >= 4.5 ? '#ffffff' : '#000000';
}

export function themeStyle(theme: SiteTheme): CSSProperties {
    return {
        '--site-accent': theme.accent,
        '--site-accent-ink': textColor(theme.accent),
        '--site-surface': theme.surface,
        '--site-ink': textColor(theme.surface),
        '--site-heading-font': fonts[theme.headingFont].family,
        '--site-body-font': fonts[theme.bodyFont].family,
    } as CSSProperties;
}
