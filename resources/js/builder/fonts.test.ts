import { readFileSync } from 'node:fs';
import { expect, test } from 'vite-plus/test';
import { appearanceVariables } from './appearance';
import registry from './style-registry.json';
import { fonts } from './theme';

const keys = Object.keys(fonts).sort();
const textKeys = Object.entries(fonts)
    .filter(([, font]) => font.group !== 'display')
    .map(([key]) => key)
    .sort();

test('the font lists agree', () => {
    expect(Object.keys(registry.fields.headingFont.options).sort()).toEqual(
        keys,
    );
    expect(Object.keys(registry.fields.bodyFont.options).sort()).toEqual(
        textKeys,
    );
    expect(Object.keys(registry.fields.buttonFont.options).sort()).toEqual(
        textKeys,
    );

    const config = readFileSync('vite.config.ts', 'utf8');
    for (const [key, font] of Object.entries(fonts)) {
        if (font.group !== 'system') {
            expect(config).toContain(`['${font.label}', '${key}',`);
        }
    }
});

test('a bundled block heading font brings its weight', () => {
    expect(
        appearanceVariables('CallToAction', { headingFont: 'bebas-neue' }),
    ).toMatchObject({ '--cta-heading-weight': 400 });
    expect(
        appearanceVariables('CallToAction', { headingFont: 'serif' }),
    ).not.toHaveProperty('--cta-heading-weight');
});
