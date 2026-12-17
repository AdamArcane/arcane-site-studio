import { blockRoot } from './block-presentation';
import type { BlockRoot } from './block-presentation';
import type { CustomField } from '@puckeditor/core';
import {
    Circle,
    Columns2,
    Facebook,
    Github,
    Globe,
    Instagram,
    Link2,
    Linkedin,
    List,
    Music2,
    Palette,
    PanelTop,
    Sparkles,
    Square,
    Squircle,
    Type,
    TypeOutline,
    X,
    Youtube,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { ChosenIcon, IconPicker } from '@/components/icon-picker';
import type { LucideIconSelection } from '@/components/icon-picker';
import type { CSSProperties } from 'react';
import { CanvasAction } from './canvas-content';
import { httpsLink, pageLink } from './block-fields';
import type { RenderDesign } from './theme';
import { hexColor, StyleColorField } from './style-color-field';
import { textColor } from './theme';

const platforms = [
    {
        key: 'instagram',
        label: 'Instagram',
        hosts: ['instagram.com'],
        icon: Instagram,
    },
    {
        key: 'facebook',
        label: 'Facebook',
        hosts: ['facebook.com', 'fb.me'],
        icon: Facebook,
    },
    { key: 'tiktok', label: 'TikTok', hosts: ['tiktok.com'], icon: Music2 },
    {
        key: 'youtube',
        label: 'YouTube',
        hosts: ['youtube.com', 'youtu.be'],
        icon: Youtube,
    },
    {
        key: 'linkedin',
        label: 'LinkedIn',
        hosts: ['linkedin.com'],
        icon: Linkedin,
    },
    { key: 'x', label: 'X', hosts: ['x.com', 'twitter.com'], icon: X },
    { key: 'github', label: 'GitHub', hosts: ['github.com'], icon: Github },
] as const;

const linkOption = { key: 'link', label: 'Link', icon: Link2 } as const;
const icons = [
    ...platforms,
    linkOption,
    { key: 'globe', label: 'Website', icon: Globe },
] as const;
const styles = [
    { key: 'outline', label: 'Outline', icon: Square },
    { key: 'solid', label: 'Solid', icon: Square, filled: true },
    { key: 'brand', label: 'Platform colors', icon: Palette },
] as const;
const layouts = [
    { key: 'row', label: 'Button row', icon: Columns2 },
    { key: 'stack', label: 'Stacked buttons', icon: List },
    { key: 'icon-top', label: 'Icon above label', icon: PanelTop },
] as const;
const iconShapes = [
    { key: 'none', label: 'Unframed icon', icon: Link2 },
    { key: 'circle', label: 'Circle', icon: Circle },
    { key: 'square', label: 'Square', icon: Square },
    { key: 'rounded', label: 'Rounded square', icon: Squircle },
] as const;
const legacyIconSizes = { small: 14, medium: 18, large: 24 } as const;
const minIconSize = 12;
const maxIconSize = 48;
const labelOptions = [
    { key: 'show', label: 'Show labels', icon: Type },
    { key: 'hide', label: 'Icons only', icon: TypeOutline },
] as const;

export type SocialLinkItem = {
    label: string;
    url: string | null;
    icon?: (typeof icons)[number]['key'] | 'auto' | LucideIconSelection;
};

export type SocialAppearance = {
    buttonStyle?: (typeof styles)[number]['key'];
    buttonLayout?: (typeof layouts)[number]['key'];
    iconShape?: (typeof iconShapes)[number]['key'];
    iconSize?: number | keyof typeof legacyIconSizes;
    iconColor?: string | null;
    iconBackground?: string | null;
    labelDisplay?: (typeof labelOptions)[number]['key'];
};

export type SocialLinksProps = SocialAppearance & { items: SocialLinkItem[] };

export const defaultSocialAppearance = {
    buttonStyle: 'outline',
    buttonLayout: 'row',
    iconShape: 'none',
    iconSize: 18,
    iconColor: null,
    iconBackground: null,
    labelDisplay: 'show',
} as const satisfies Required<SocialAppearance>;

function iconPixels(size?: SocialAppearance['iconSize']) {
    if (typeof size === 'number' && Number.isInteger(size)) {
        return Math.min(maxIconSize, Math.max(minIconSize, size));
    }

    return typeof size === 'string'
        ? (legacyIconSizes[size] ?? defaultSocialAppearance.iconSize)
        : defaultSocialAppearance.iconSize;
}

type IconOption<Value extends string> = {
    key: Value;
    label: string;
    icon: LucideIcon;
    filled?: boolean;
};

function IconChoices<Value extends string>({
    label,
    options,
    value,
    onChange,
    readOnly,
    showLabels = false,
}: {
    label: string;
    options: readonly IconOption<Value>[];
    value: string;
    onChange: (value: Value) => void;
    readOnly?: boolean;
    showLabels?: boolean;
}) {
    return (
        <div className="editor-inspector-field">
            <span>{label}</span>
            <div
                className={
                    showLabels
                        ? 'editor-inspector-icon-bar editor-social-options editor-social-options-labeled'
                        : 'editor-inspector-icon-bar editor-social-options'
                }
                role="group"
                aria-label={label}
            >
                {options.map(({ key, label, icon: Icon, filled }) => (
                    <button
                        key={key}
                        type="button"
                        title={label}
                        aria-label={label}
                        aria-pressed={value === key}
                        disabled={readOnly}
                        onClick={() => onChange(key)}
                    >
                        <Icon
                            size={18}
                            fill={filled ? 'currentColor' : 'none'}
                            aria-hidden="true"
                        />
                        {showLabels && <span>{label}</span>}
                    </button>
                ))}
            </div>
        </div>
    );
}

const quickIcons = [
    { key: 'auto', label: 'Automatic icon', icon: Sparkles },
    ...icons,
] as const;

export const socialIconField: CustomField<SocialLinkItem['icon']> = {
    type: 'custom',
    label: 'Link icon',
    render: ({ value, onChange, readOnly }) => (
        <div className="grid gap-2">
            <IconChoices
                label="Link icon"
                options={quickIcons}
                value={value ?? 'auto'}
                onChange={onChange}
                readOnly={readOnly}
            />
            <IconPicker value={value} onChange={onChange} disabled={readOnly} />
        </div>
    ),
};

function socialChoiceField<Value extends string>(
    label: string,
    options: readonly IconOption<Value>[],
    fallback: Value,
): CustomField<Value | undefined> {
    return {
        type: 'custom',
        render: ({ value, onChange, readOnly }) => (
            <IconChoices
                label={label}
                options={options}
                value={value ?? fallback}
                onChange={onChange}
                readOnly={readOnly}
                showLabels
            />
        ),
    };
}

const iconSizeField: CustomField<SocialAppearance['iconSize']> = {
    type: 'custom',
    render: ({ id, value, onChange, readOnly }) => {
        const size = iconPixels(value);

        return (
            <div className="editor-social-style-field">
                <div className="editor-social-size-label">
                    <label htmlFor={id}>Icon size</label>
                    <output htmlFor={id}>{size} px</output>
                </div>
                <input
                    id={id}
                    type="range"
                    min={minIconSize}
                    max={maxIconSize}
                    step={1}
                    value={size}
                    aria-valuetext={`${size} pixels`}
                    disabled={readOnly}
                    onChange={(event) =>
                        onChange(event.currentTarget.valueAsNumber)
                    }
                />
            </div>
        );
    },
};

function socialColorField(
    label: string,
    defaultSwatch: string,
): CustomField<string | null | undefined> {
    return {
        type: 'custom',
        render: ({ value, onChange, readOnly }) => (
            <StyleColorField
                label={label}
                defaultSwatch={defaultSwatch}
                value={value}
                onChange={onChange}
                readOnly={readOnly ?? false}
            />
        ),
    };
}

export const socialAppearanceFields = {
    buttonStyle: socialChoiceField(
        'Button style',
        styles,
        defaultSocialAppearance.buttonStyle,
    ),
    buttonLayout: socialChoiceField(
        'Button layout',
        layouts,
        defaultSocialAppearance.buttonLayout,
    ),
    labelDisplay: socialChoiceField(
        'Labels',
        labelOptions,
        defaultSocialAppearance.labelDisplay,
    ),
    iconShape: socialChoiceField(
        'Icon shape',
        iconShapes,
        defaultSocialAppearance.iconShape,
    ),
    iconSize: iconSizeField,
    iconColor: socialColorField('Icon color', '#24292f'),
    iconBackground: socialColorField('Shape color', '#eeeeee'),
};

export function defaultSocialLinks(): SocialLinkItem[] {
    return platforms.slice(0, 5).map(({ label }) => ({ label, url: null }));
}

function socialIcon(item: SocialLinkItem) {
    const override = icons.find(({ key }) => key === item.icon);
    if (override) {
        return override;
    }

    const external = httpsLink(item.url);
    if (external) {
        const host = new URL(external).hostname;

        return (
            platforms.find(({ hosts }) =>
                hosts.some(
                    (domain) => host === domain || host.endsWith(`.${domain}`),
                ),
            ) ?? linkOption
        );
    }

    return !item.url
        ? (platforms.find(
              ({ label }) =>
                  label.toLowerCase() === item.label.trim().toLowerCase(),
          ) ?? linkOption)
        : linkOption;
}

function SocialIcon({ item, size }: { item: SocialLinkItem; size: number }) {
    const { icon: Icon } = socialIcon(item);
    return (
        <ChosenIcon
            value={item.icon}
            size={size}
            fallback={<Icon size={size} aria-hidden="true" />}
        />
    );
}

export function SocialLinkSummary({ item }: { item: SocialLinkItem }) {
    return (
        <span className="editor-social-summary">
            <SocialIcon item={item} size={16} />
            <span>{item.label || 'Social profile'}</span>
        </span>
    );
}

export function SocialLinks({
    items,
    buttonStyle = defaultSocialAppearance.buttonStyle,
    buttonLayout = defaultSocialAppearance.buttonLayout,
    iconShape = defaultSocialAppearance.iconShape,
    iconSize,
    iconColor,
    iconBackground,
    labelDisplay = defaultSocialAppearance.labelDisplay,
    design,
    editing,
    blockId,
    root,
}: SocialLinksProps & {
    root?: BlockRoot;
    blockId?: string;
    design?: RenderDesign;
    editing: boolean;
}) {
    const links = items
        .map((item) => ({ item, href: pageLink(item.url, design) }))
        .filter(({ href }) => Boolean(href) || editing);

    if (!editing && links.length === 0) {
        return null;
    }

    const shapeColor =
        iconShape === 'none' ? undefined : hexColor(iconBackground);
    const glyphColor =
        hexColor(iconColor) ?? (shapeColor ? textColor(shapeColor) : undefined);

    return (
        <nav
            {...blockRoot(
                root,
                'site-widget site-widget-links site-social-links',
            )}
            aria-label="Social links"
            data-button-style={buttonStyle}
            data-button-layout={buttonLayout}
            data-icon-shape={iconShape}
            data-label-display={labelDisplay}
            style={
                {
                    '--social-icon-size': `${iconPixels(iconSize)}px`,
                    '--social-icon-color': glyphColor,
                    '--social-icon-fill': shapeColor,
                } as CSSProperties
            }
        >
            {links.map(({ item, href }, index) => {
                const { key } = socialIcon(item);
                const label = item.label || 'Social profile';
                const iconOnly = labelDisplay === 'hide';

                const content = (
                    <>
                        <span className="site-social-icon" aria-hidden="true">
                            <SocialIcon item={item} size={18} />
                        </span>
                        {!iconOnly && label}
                        {editing && !href && (
                            <span
                                className="site-social-missing-link"
                                role="img"
                                aria-label="No link added"
                                title="No link added"
                            >
                                !
                            </span>
                        )}
                    </>
                );

                return editing ? (
                    <CanvasAction
                        key={index}
                        blockId={blockId}
                        itemIndex={index}
                        className="site-social-link"
                        data-part="button"
                        editLabel={`Edit social link: ${label}${!href ? ', no link added' : ''}`}
                        data-icon={key}
                        data-configured={Boolean(href)}
                    >
                        {content}
                    </CanvasAction>
                ) : (
                    <a
                        key={index}
                        className="site-social-link"
                        data-part="button"
                        href={href}
                        aria-label={iconOnly ? label : undefined}
                        title={iconOnly ? label : undefined}
                        data-icon={key}
                    >
                        {content}
                    </a>
                );
            })}
        </nav>
    );
}
