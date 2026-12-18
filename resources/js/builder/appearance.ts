import type { CSSProperties } from 'react';
import registry from './style-registry.json';
import { fonts, textColor } from './theme';

export type Appearance = Record<string, string | number | undefined>;
type Field = { label: string } & (
    | {
          kind: 'number';
          min: number;
          max: number;
          unit: string;
          control?: 'slider';
      }
    | { kind: 'color' }
    | { kind: 'image' }
    | {
          kind: 'choice';
          options: Record<string, string>;
          format?: 'font' | 'weight';
      }
);
const fields = registry.fields as Record<string, Field>;
const groups = registry.groups as Record<string, string[]>;
const blocks = registry.blocks as Record<string, string[]>;
const fontWeights: Record<string, number> = {
    normal: 400,
    medium: 500,
    semibold: 600,
    bold: 700,
};

export function appearanceGroups(type: string) {
    const names =
        type === 'Container' ? registry.container : (blocks[type] ?? []);
    return names.map((label) => ({
        label,
        fields: groups[label].map((key) => ({ key, ...fields[key] })),
    }));
}

export function appearanceVariables(type: string, value?: Appearance | null) {
    if (!value) {
        return undefined;
    }

    const scope =
        type === 'CallToAction'
            ? 'cta'
            : type === 'Container'
              ? 'block'
              : 'content';
    const custom: Record<string, string | number> = {};
    for (const { fields: groupFields } of appearanceGroups(type)) {
        for (const field of groupFields) {
            const setting = value[field.key];
            const property =
                `--${scope}-` +
                field.key.replace(
                    /[A-Z]/g,
                    (letter) => '-' + letter.toLowerCase(),
                );
            if (field.kind === 'number' && typeof setting === 'number') {
                custom[property] = setting + field.unit;
            } else if (
                field.kind === 'color' &&
                typeof setting === 'string' &&
                /^#[\da-f]{6}$/i.test(setting)
            ) {
                custom[property] = setting;
            } else if (
                field.kind === 'choice' &&
                typeof setting === 'string' &&
                Object.hasOwn(field.options, setting)
            ) {
                if (field.format === 'font') {
                    custom[property] =
                        fonts[setting as keyof typeof fonts].family;
                } else if (field.format === 'weight') {
                    custom[property] = fontWeights[setting];
                } else {
                    custom[property] = setting;
                }
            }
        }
    }

    function useContrast(background: string, color: string) {
        const fill = custom[`--${scope}-${background}`];
        if (typeof fill === 'string' && !custom[`--${scope}-${color}`]) {
            custom[`--${scope}-${color}`] = textColor(fill);
        }
    }

    // A chosen bundled face brings its own heading weight, so one-weight faces
    // are never faux-bolded. System stacks keep the block's earlier weight.
    const headingFont = fonts[value.headingFont as keyof typeof fonts];
    if (headingFont && headingFont.group !== 'system' && !value.headingWeight) {
        custom[`--${scope}-heading-weight`] = headingFont.weight;
    }

    useContrast('background-color', 'foreground-color');
    // Text on a picture follows the overlay, which is what sits behind it.
    if (!value.backgroundColor && value.backgroundImage) {
        useContrast('overlay-color', 'foreground-color');
    }
    useContrast('card-background', 'card-color');
    useContrast('field-background', 'field-color');
    useContrast('button-background', 'button-color');
    if (!value.buttonColor) {
        useContrast('button-hover-background', 'button-hover-color');
    }
    if (
        value.buttonBorderStyle ||
        value.buttonBorderColor ||
        value.buttonHoverBorderColor
    ) {
        custom[`--${scope}-default-border-width`] = '1px';
    }
    const borderWidth = custom['--content-card-border-width'];
    const bordered = borderWidth !== undefined && borderWidth !== '0px';
    if (bordered) {
        custom['--content-card-border-style'] = 'solid';
    }
    // Content needs room inside a box the owner can see.
    if (bordered || custom['--content-card-background']) {
        custom['--content-card-boxed-padding'] = '1rem';
    }
    if (typeof value.gridColumns === 'string') {
        custom['--content-grid-columns-tablet'] = Math.min(
            2,
            Number(value.gridColumns),
        );
    }

    return Object.keys(custom).length ? (custom as CSSProperties) : undefined;
}
