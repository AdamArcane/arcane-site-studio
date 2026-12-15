const studio = (
    import.meta.env.STUDIO_URL || 'https://studio.arcanesites.com'
).replace(/\/$/, '');
const demoDomain = import.meta.env.DEMO_DOMAIN;

export const source = (
    import.meta.env.SOURCE_REPOSITORY_URL ||
    'https://github.com/AdamArcane/arcanesites'
).replace(/\/$/, '');
export const install = `${source}#local-setup`;
export const indexable = import.meta.env.MARKETING_INDEXABLE === 'true';
export const login = `${studio}/login`;
export const signup = `${studio}/register`;
export const terms = `${studio}/terms`;
export const privacy = `${studio}/privacy`;
export const paths = {
    home: '/',
    features: '/features/',
    examples: '/examples/',
    pricing: '/pricing/',
} as const;
export type Page = keyof typeof paths;

export const examples = [
    {
        slug: 'field-notes-club',
        name: 'Field Notes Club',
        audience: 'Creator',
        summary:
            'A home for a newsletter, a few favorite stories, and the links readers ask for.',
    },
    {
        slug: 'spoke-and-spanner',
        name: 'Spoke & Spanner',
        audience: 'Solo business',
        summary:
            'A bike repair site with a list of services and a contact form for new inquiries.',
    },
    {
        slug: 'kiln-notes',
        name: 'Kiln Notes',
        audience: 'Hobby project',
        summary:
            'A small ceramics gallery and a place to document experiments as they happen.',
    },
].map((example) => ({
    ...example,
    url: demoDomain ? `https://demo-${example.slug}.${demoDomain}/` : null,
}));
export type Example = (typeof examples)[number];

export const plus = { monthly: '$10', yearly: '$96' };
