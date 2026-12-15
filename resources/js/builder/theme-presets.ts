import type { SiteTheme } from './theme';

export type ThemePreset = { id: string; label: string; theme: SiteTheme };

/** Ready-made looks. Choosing one fills the theme form; nothing stores the id. */
export const themePresets: ThemePreset[] = [
    {
        id: 'midnight',
        label: 'Midnight',
        theme: {
            accent: '#2540d9',
            surface: '#ffffff',
            headingFont: 'inter',
            bodyFont: 'inter',
            radius: 'soft',
        },
    },
    {
        id: 'editorial',
        label: 'Editorial',
        theme: {
            accent: '#8a2b2b',
            surface: '#fbf7f2',
            headingFont: 'fraunces',
            bodyFont: 'inter',
            radius: 'soft',
        },
    },
    {
        id: 'garden',
        label: 'Garden',
        theme: {
            accent: '#2f6f4f',
            surface: '#f6f8f3',
            headingFont: 'playfair',
            bodyFont: 'dm-sans',
            radius: 'soft',
        },
    },
    {
        id: 'coast',
        label: 'Coast',
        theme: {
            accent: '#0e7490',
            surface: '#f7fbfc',
            headingFont: 'jakarta',
            bodyFont: 'jakarta',
            radius: 'round',
        },
    },
    {
        id: 'ember',
        label: 'Ember',
        theme: {
            accent: '#c2410c',
            surface: '#fffaf5',
            headingFont: 'dm-serif',
            bodyFont: 'manrope',
            radius: 'soft',
        },
    },
    {
        id: 'noir',
        label: 'Noir',
        theme: {
            accent: '#141414',
            surface: '#ffffff',
            headingFont: 'space-grotesk',
            bodyFont: 'inter',
            radius: 'sharp',
        },
    },
    {
        id: 'blush',
        label: 'Blush',
        theme: {
            accent: '#b83280',
            surface: '#fff7fb',
            headingFont: 'lora',
            bodyFont: 'dm-sans',
            radius: 'round',
        },
    },
    {
        id: 'sand',
        label: 'Sand',
        theme: {
            accent: '#8a6a3c',
            surface: '#faf6ee',
            headingFont: 'lora',
            bodyFont: 'manrope',
            radius: 'soft',
        },
    },
];
