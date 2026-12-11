import type { Config, Data } from '@puckeditor/core';
import './site.css';

type Copy = { heading: string; body: string | null };
type Sections = {
    Hero: Copy;
    Text: Copy;
    CallToAction: Copy & { linkLabel: string; linkUrl: string };
};

export type BuilderDocument = Data<Sections>;

function httpsLink(url: string): string | undefined {
    try {
        const parsed = new URL(url);

        return parsed.protocol === 'https:' ? parsed.href : undefined;
    } catch {
        return undefined;
    }
}

export const config: Config<Sections> = {
    root: { fields: {} },
    components: {
        Hero: {
            fields: {
                heading: { type: 'text', label: 'Heading' },
                body: { type: 'textarea', label: 'Body' },
            },
            defaultProps: {
                heading: 'Tell your story',
                body: 'Give visitors a clear introduction to your business.',
            },
            render: ({ heading, body }) => (
                <section className="site-section site-hero">
                    <div className="site-section-inner">
                        <h1>{heading}</h1>
                        {body && <p>{body}</p>}
                    </div>
                </section>
            ),
        },
        Text: {
            label: 'Text section',
            fields: {
                heading: { type: 'text', label: 'Heading' },
                body: { type: 'textarea', label: 'Body' },
            },
            defaultProps: {
                heading: 'About us',
                body: 'Share what makes your business different.',
            },
            render: ({ heading, body }) => (
                <section className="site-section">
                    <div className="site-section-inner">
                        <h2>{heading}</h2>
                        {body && <p>{body}</p>}
                    </div>
                </section>
            ),
        },
        CallToAction: {
            label: 'Call to action',
            fields: {
                heading: { type: 'text', label: 'Heading' },
                body: { type: 'textarea', label: 'Body' },
                linkLabel: { type: 'text', label: 'Button label' },
                linkUrl: { type: 'text', label: 'Button URL (HTTPS)' },
            },
            defaultProps: {
                heading: 'Ready to get started?',
                body: 'Tell visitors what to do next.',
                linkLabel: 'Learn more',
                linkUrl: 'https://example.com/',
            },
            render: ({ heading, body, linkLabel, linkUrl, puck }) => (
                <section className="site-section site-cta">
                    <div className="site-section-inner">
                        <h2>{heading}</h2>
                        {body && <p>{body}</p>}
                        {puck.isEditing ? (
                            <span className="site-button">{linkLabel}</span>
                        ) : (
                            <a
                                className="site-button"
                                href={httpsLink(linkUrl)}
                            >
                                {linkLabel}
                            </a>
                        )}
                    </div>
                </section>
            ),
        },
    },
};
