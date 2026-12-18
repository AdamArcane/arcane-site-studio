import { EyeOff, Monitor, Smartphone, Tablet } from 'lucide-react';
import { createContext, useContext } from 'react';
import type { CSSProperties, ReactNode } from 'react';
import { appearanceVariables } from './appearance';
import { useSiteImage } from './site-media';
import type { RenderDesign } from './theme';
import type { Appearance } from './appearance';

export const styleOptions = {
    tone: {
        default: 'Block default',
        surface: 'Page background',
        tint: 'Soft accent',
        accent: 'Brand color',
        custom: 'Custom',
    },
    alignment: {
        default: 'Block default',
        left: 'Left',
        center: 'Center',
        right: 'Right',
    },
    spacing: {
        default: 'Block default',
        compact: 'Compact',
        spacious: 'Spacious',
    },
    width: { default: 'Block default', narrow: 'Narrow', wide: 'Wide' },
} as const;

export const screenOptions = [
    { key: 'desktop', label: 'Desktop', icon: Monitor },
    { key: 'tablet', label: 'Tablet', icon: Tablet },
    { key: 'mobile', label: 'Mobile', icon: Smartphone },
] as const;

export type Screen = (typeof screenOptions)[number]['key'];

const visibilityScreens = {
    all: ['desktop', 'tablet', 'mobile'],
    desktop: ['desktop', 'tablet'],
    mobile: ['mobile'],
    hidden: [],
    'desktop-only': ['desktop'],
    tablet: ['tablet'],
    'mobile-tablet': ['tablet', 'mobile'],
    'mobile-desktop': ['desktop', 'mobile'],
} as const satisfies Record<string, readonly Screen[]>;

export type Visibility = keyof typeof visibilityScreens;

/** The published site's design, for images when no editor is providing them. */
export const PublishedDesign = createContext<RenderDesign | undefined>(
    undefined,
);

export const PreviewScreen = createContext<Screen | null>(null);

/** Top-level sections the site theme tints to alternate backgrounds. */
export const RhythmContext = createContext<ReadonlySet<string>>(new Set());

export function screensFor(visibility: Visibility): readonly Screen[] {
    return visibilityScreens[visibility] ?? visibilityScreens.all;
}

export function toggleScreen(
    visibility: Visibility,
    screen: Screen,
): Visibility {
    const selected = screensFor(visibility);
    const next = selected.includes(screen)
        ? selected.filter((item) => item !== screen)
        : [...selected, screen];

    const modes = Object.keys(visibilityScreens) as Visibility[];
    return (
        modes.find((mode) => {
            const screens = screensFor(mode);
            return (
                screens.length === next.length &&
                screens.every((item) => next.includes(item))
            );
        }) ?? 'all'
    );
}

type StyleOptions = typeof styleOptions;

export type BlockPresentation = {
    [K in keyof StyleOptions]?: keyof StyleOptions[K];
} & {
    anchor?: string | null;
    /** Space-separated names, rendered with a `custom-` prefix. */
    classes?: string | null;
    visibility?: Visibility;
    container?: Appearance | null;
};

/**
 * Names that website owners target from their custom CSS. Published sites
 * depend on them, so never rename one.
 */
export const blockNames: Record<string, string> = {
    Hero: 'hero',
    Text: 'rich-text',
    ImageText: 'image-and-text',
    Services: 'services',
    Gallery: 'gallery',
    Testimonials: 'testimonials',
    Faq: 'faq',
    BusinessInfo: 'contact-details',
    Pricing: 'pricing',
    Team: 'team',
    ContactForm: 'contact-form',
    CallToAction: 'call-to-action',
    Image: 'image',
    ButtonGroup: 'button-group',
    SocialLinks: 'social-links',
    ClickToCall: 'click-to-call',
    Video: 'video',
    Booking: 'calendly',
    Map: 'map',
    Columns: 'columns',
};

export type BlockRoot = { name: string; classes?: string | null };

/** Attributes for a block's own outermost element. */
export function blockRoot(root: BlockRoot | undefined, className: string) {
    const custom = (root?.classes ?? '')
        .split(/\s+/)
        .filter((name) => /^[A-Za-z0-9-]+$/.test(name))
        .map((name) => `custom-${name}`);

    return {
        className: [className, ...custom].join(' '),
        'data-block': root?.name,
    };
}

export type StyledBlocks<Blocks> = {
    [K in keyof Blocks]: Blocks[K] & {
        presentation?: BlockPresentation;
        contentStyle?: Appearance | null;
    };
};

export function PresentedBlock({
    value,
    type,
    contentStyle,
    editing,
    children,
}: {
    value?: BlockPresentation;
    type?: string;
    contentStyle?: Appearance | null;
    editing: boolean;
    children: ReactNode;
}) {
    const previewScreen = useContext(PreviewScreen);
    const backgroundImage = useSiteImage(
        typeof value?.container?.backgroundImage === 'string'
            ? value.container.backgroundImage
            : null,
        useContext(PublishedDesign),
    );

    const contentVariables = type && appearanceVariables(type, contentStyle);
    if ((!value || !Object.keys(value).length) && !contentVariables) {
        return children;
    }

    const {
        tone,
        alignment,
        spacing,
        width,
        anchor,
        visibility = 'all',
        container,
    } = value ?? {};
    if (!editing && visibility === 'hidden') {
        return null;
    }

    const screens = screensFor(visibility);
    const screenLabels = screenOptions
        .filter(({ key }) => screens.includes(key))
        .map(({ label }) => label);
    const visibilityLabel = screens.length
        ? `Visible on ${screenLabels.join(', ')}`
        : 'Draft editor only';

    return (
        <div
            id={
                anchor && /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(anchor)
                    ? `section-${anchor}`
                    : undefined
            }
            className="site-presented-block"
            style={
                {
                    ...(contentVariables || undefined),
                    ...appearanceVariables('Container', container),
                    ...(backgroundImage && {
                        '--block-background-image': `url(${JSON.stringify(backgroundImage.url)})`,
                    }),
                } as CSSProperties
            }
            data-content-style={contentVariables ? type : undefined}
            data-custom-background={
                container?.backgroundColor || backgroundImage ? true : undefined
            }
            data-background-image={backgroundImage ? true : undefined}
            data-background-overlay={
                backgroundImage &&
                (container?.overlayColor || container?.overlayOpacity)
                    ? true
                    : undefined
            }
            data-outer-border={
                container?.borderColor || container?.borderWidth !== undefined
                    ? true
                    : undefined
            }
            data-outer-radius={
                container?.radius !== undefined ? true : undefined
            }
            data-custom-padding={
                container?.paddingX !== undefined ||
                container?.paddingY !== undefined
                    ? true
                    : undefined
            }
            data-image-side={
                type === 'ImageText' ? contentStyle?.imageSide : undefined
            }
            data-button-stack={
                type === 'ButtonGroup' &&
                contentStyle?.buttonGroupLayout === 'column'
                    ? true
                    : undefined
            }
            data-tone={tone}
            data-alignment={alignment}
            data-spacing={spacing}
            data-width={width}
            data-visibility={visibility}
            data-editing={editing || undefined}
            data-preview-screen={previewScreen ?? undefined}
            data-on-desktop={screens.includes('desktop')}
            data-on-tablet={screens.includes('tablet')}
            data-on-mobile={screens.includes('mobile')}
        >
            {editing && visibility !== 'all' && (
                <span
                    className="site-block-visibility"
                    aria-label={visibilityLabel}
                    title={visibilityLabel}
                >
                    {screens.length ? (
                        screenOptions
                            .filter(({ key }) => screens.includes(key))
                            .map(({ key, icon: Icon }) => (
                                <Icon key={key} size={15} aria-hidden="true" />
                            ))
                    ) : (
                        <EyeOff size={15} aria-hidden="true" />
                    )}
                </span>
            )}
            {children}
        </div>
    );
}
