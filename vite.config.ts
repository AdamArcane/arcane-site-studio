import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig, lazyPlugins } from 'vite-plus';

const sans = [400, 500, 600, 700];
const display = [400, 500, 600, 700];
// Family, alias (the theme key in resources/js/builder/theme.ts), weights.
const siteFonts: [string, string, number[]][] = [
    ['Inter', 'inter', sans],
    ['DM Sans', 'dm-sans', sans],
    ['Manrope', 'manrope', [400, 500, 600, 700, 800]],
    ['Plus Jakarta Sans', 'jakarta', [400, 500, 600, 700, 800]],
    ['Space Grotesk', 'space-grotesk', [400, 500, 600, 700]],
    ['Fraunces', 'fraunces', display],
    ['Playfair Display', 'playfair', display],
    ['Lora', 'lora', display],
    ['DM Serif Display', 'dm-serif', [400]],
    ['Work Sans', 'work-sans', sans],
    ['Outfit', 'outfit', sans],
    ['Montserrat', 'montserrat', sans],
    ['Poppins', 'poppins', sans],
    ['Nunito', 'nunito', sans],
    ['Merriweather', 'merriweather', display],
    ['EB Garamond', 'eb-garamond', display],
    ['Libre Baskerville', 'libre-baskerville', [400, 700]],
    ['Cormorant Garamond', 'cormorant', display],
    ['Oswald', 'oswald', display],
    ['Bebas Neue', 'bebas-neue', [400]],
    ['Caveat', 'caveat', display],
];

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.tsx',
                'resources/js/published.tsx',
            ],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
                // Website fonts. Published pages preload none and request only
                // the families their theme selects (see SiteDesign::fontAliases).
                ...siteFonts.map(([family, alias, weights]) =>
                    bunny(family, { alias, weights, preload: false }),
                ),
            ],
        }),
        inertia(),
        react({ compiler: true }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
    ]),
    server: {
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.github/**',
            'composer.json',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});
