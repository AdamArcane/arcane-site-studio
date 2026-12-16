/**
 * Fields that offer AI suggestions, by block type. Facts, links, and other
 * people's words are left out on purpose. The server enforces the same list in
 * app/SiteGeneration/FieldRewriter.php.
 */
const copy = ['heading', 'body'];
const offer = ['items.title', 'items.body', 'items.linkLabel'];

export const rewriteFields: Record<string, string[]> = {
    Hero: ['eyebrow', ...copy, 'linkLabel', 'secondaryLabel'],
    Text: ['heading', 'bodyHtml'],
    CallToAction: [...copy, 'linkLabel'],
    ImageText: copy,
    ContactForm: [...copy, 'confirmationMessage'],
    Services: [...copy, ...offer],
    Gallery: [...copy, 'items.caption'],
    Testimonials: copy,
    Faq: [...copy, 'items.question', 'items.answer'],
    BusinessInfo: copy,
    Pricing: [...copy, ...offer],
    Team: [...copy, 'items.role', 'items.body'],
    ButtonGroup: ['items.label'],
    Image: ['caption'],
    ClickToCall: ['label'],
    Video: copy,
    Booking: copy,
    Map: copy,
};

/** `items[2].answer` is listed as `items.answer`. */
export function rewriteKey(type: string, name: string): string | null {
    const key = name.replace(/\[\d+\]/g, '');

    return rewriteFields[type]?.includes(key) ? key : null;
}
