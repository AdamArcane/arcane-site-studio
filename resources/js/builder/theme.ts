import type { CSSProperties } from 'react';
import type { ContactTarget } from './contact-form';
import type { ChromeDesign } from './site-chrome';

const sansStack = 'system-ui, -apple-system, "Segoe UI", sans-serif';
const serifStack = 'Georgia, "Times New Roman", serif';
const cursiveStack = '"Segoe Print", "Bradley Hand", cursive';

// Keys must match SiteDesign::FONTS and the aliases in vite.config.ts.
export const fonts = {
    serif: {
        label: 'Classic serif',
        family: 'Georgia, serif',
        group: 'system',
        weight: 400,
    },
    sans: {
        label: 'System sans',
        family: 'system-ui, sans-serif',
        group: 'system',
        weight: 400,
    },
    mono: {
        label: 'Monospace',
        family: 'ui-monospace, monospace',
        group: 'system',
        weight: 400,
    },
    inter: {
        label: 'Inter',
        family: `"Inter", ${sansStack}`,
        group: 'sans',
        weight: 700,
    },
    'dm-sans': {
        label: 'DM Sans',
        family: `"DM Sans", ${sansStack}`,
        group: 'sans',
        weight: 700,
    },
    manrope: {
        label: 'Manrope',
        family: `"Manrope", ${sansStack}`,
        group: 'sans',
        weight: 700,
    },
    jakarta: {
        label: 'Plus Jakarta Sans',
        family: `"Plus Jakarta Sans", ${sansStack}`,
        group: 'sans',
        weight: 700,
    },
    'space-grotesk': {
        label: 'Space Grotesk',
        family: `"Space Grotesk", ${sansStack}`,
        group: 'sans',
        weight: 600,
    },
    fraunces: {
        label: 'Fraunces',
        family: `"Fraunces", ${serifStack}`,
        group: 'serif',
        weight: 600,
    },
    playfair: {
        label: 'Playfair Display',
        family: `"Playfair Display", ${serifStack}`,
        group: 'serif',
        weight: 600,
    },
    lora: {
        label: 'Lora',
        family: `"Lora", ${serifStack}`,
        group: 'serif',
        weight: 600,
    },
    'dm-serif': {
        label: 'DM Serif Display',
        family: `"DM Serif Display", ${serifStack}`,
        group: 'serif',
        weight: 400,
    },
    'work-sans': {
        label: 'Work Sans',
        family: `"Work Sans", ${sansStack}`,
        group: 'sans',
        weight: 700,
    },
    outfit: {
        label: 'Outfit',
        family: `"Outfit", ${sansStack}`,
        group: 'sans',
        weight: 700,
    },
    montserrat: {
        label: 'Montserrat',
        family: `"Montserrat", ${sansStack}`,
        group: 'sans',
        weight: 700,
    },
    poppins: {
        label: 'Poppins',
        family: `"Poppins", ${sansStack}`,
        group: 'sans',
        weight: 600,
    },
    nunito: {
        label: 'Nunito',
        family: `"Nunito", ${sansStack}`,
        group: 'sans',
        weight: 700,
    },
    merriweather: {
        label: 'Merriweather',
        family: `"Merriweather", ${serifStack}`,
        group: 'serif',
        weight: 700,
    },
    'eb-garamond': {
        label: 'EB Garamond',
        family: `"EB Garamond", ${serifStack}`,
        group: 'serif',
        weight: 600,
    },
    'libre-baskerville': {
        label: 'Libre Baskerville',
        family: `"Libre Baskerville", ${serifStack}`,
        group: 'serif',
        weight: 700,
    },
    cormorant: {
        label: 'Cormorant Garamond',
        family: `"Cormorant Garamond", ${serifStack}`,
        group: 'serif',
        weight: 600,
    },
    oswald: {
        label: 'Oswald',
        family: `"Oswald", ${sansStack}`,
        group: 'display',
        weight: 600,
    },
    'bebas-neue': {
        label: 'Bebas Neue',
        family: `"Bebas Neue", ${sansStack}`,
        group: 'display',
        weight: 400,
    },
    caveat: {
        label: 'Caveat',
        family: `"Caveat", ${cursiveStack}`,
        group: 'display',
        weight: 700,
    },
} as const;

export type FontKey = keyof typeof fonts;

/** Picker sections. Display faces are offered for headings only. */
export const fontGroups = [
    ['system', 'System'],
    ['sans', 'Sans serif'],
    ['serif', 'Serif'],
    ['display', 'Display and script'],
] as const;

export const radii = {
    sharp: { label: 'Sharp', value: '0px', card: '0px', pill: '0px' },
    soft: { label: 'Soft', value: '10px', card: '16px', pill: '10px' },
    round: { label: 'Round', value: '999px', card: '24px', pill: '999px' },
} as const;

export type RadiusKey = keyof typeof radii;

export type SiteTheme = {
    accent: string;
    surface: string;
    headingFont: FontKey;
    bodyFont: FontKey;
    /** Missing means soft. */
    radius?: RadiusKey;
    /** Missing means plain: every section uses the surface color. */
    rhythm?: RhythmKey;
};

export type RhythmKey = 'plain' | 'alternate';

export const rhythms: Record<RhythmKey, string> = {
    plain: 'Plain: every section on the page color',
    alternate: 'Alternating: every second section tinted',
};

// Content sections that take part in alternating backgrounds. Heroes, call to
// action bands, and small widgets keep their own look and restart the pattern.
const rhythmTypes = new Set([
    'Text',
    'ImageText',
    'Services',
    'Gallery',
    'Testimonials',
    'Faq',
    'BusinessInfo',
    'Pricing',
    'Team',
    'ContactForm',
    'Video',
    'Booking',
    'Map',
]);

type RhythmBlock = {
    type: string;
    props: { id: string; presentation?: { tone?: string } };
};

/** IDs of top-level sections that receive the tinted background, in page order. */
export function tintedBlockIds(
    content: readonly RhythmBlock[],
    theme: SiteTheme,
): ReadonlySet<string> {
    const ids = new Set<string>();
    if (theme.rhythm !== 'alternate') {
        return ids;
    }

    let position = 0;
    for (const block of content) {
        if (!rhythmTypes.has(block.type)) {
            position = 0;
            continue;
        }
        // An explicit background choice is kept and still counts as a position.
        if (position % 2 === 1 && !block.props.presentation?.tone) {
            ids.add(block.props.id);
        }
        position += 1;
    }

    return ids;
}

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
    /** Whether this website can use custom CSS, so blocks offer class names. */
    customCss?: boolean;
    pageLinks?: Record<string, string>;
    /** The website's pages, for link suggestions in the editor. */
    pages?: { title: string; path: string }[];
    chrome?: ChromeDesign | null;
    images: SiteImage[];
};

export type SiteDesign = RenderDesign & {
    siteId: number;
    stockImages?: boolean;
};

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
    const radius = radii[theme.radius ?? 'soft'] ?? radii.soft;
    const onAccent = textColor(theme.accent);

    return {
        '--site-radius': radius.value,
        '--site-radius-card': radius.card,
        // Hero gradients drift away from the text color so contrast never drops.
        '--site-accent-shade': onAccent === '#ffffff' ? '#000000' : '#ffffff',
        '--site-accent': theme.accent,
        '--site-accent-ink': textColor(theme.accent),
        '--site-surface': theme.surface,
        '--site-ink': textColor(theme.surface),
        '--site-heading-font': fonts[theme.headingFont].family,
        '--site-heading-weight': fonts[theme.headingFont].weight,
        '--site-body-font': fonts[theme.bodyFont].family,
    } as CSSProperties;
}
