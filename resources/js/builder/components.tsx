import type { Config, Data } from '@puckeditor/core';
import { ContactForm } from './contact-form';
import { themeStyle } from './theme';
import type { RenderDesign } from './theme';
import './site.css';

type Copy = { heading: string; body: string | null };
type Sections = {
    Hero: Copy;
    Text: Copy;
    ContactForm: Copy;
    ImageText: Copy & { assetId: string | null; alt: string | null };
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

export function builderConfig(design?: RenderDesign): Config<Sections> {
    return {
        root: {
            fields: {},
            render: ({ children }) => (
                <div
                    className="site-theme"
                    style={design && themeStyle(design.theme)}
                >
                    {children}
                </div>
            ),
        },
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
            ContactForm: {
                label: 'Contact form',
                fields: {
                    heading: { type: 'text', label: 'Heading' },
                    body: { type: 'textarea', label: 'Body' },
                },
                defaultProps: { heading: 'Get in touch', body: null },
                render: ({ id, heading, body }) => (
                    <section className="site-section">
                        <div className="site-section-inner">
                            <h2>{heading}</h2>
                            {body && <p>{body}</p>}
                            <ContactForm id={id} target={design?.contact} />
                        </div>
                    </section>
                ),
            },
            ImageText: {
                label: 'Image and text',
                fields: {
                    heading: { type: 'text', label: 'Heading' },
                    body: { type: 'textarea', label: 'Body' },
                    assetId: {
                        type: 'custom',
                        label: 'Library image',
                        render: ({ id, value, onChange, readOnly }) => (
                            <select
                                id={id}
                                aria-label="Library image"
                                className="w-full min-w-0 rounded-md border bg-background p-2 text-sm"
                                value={value ?? ''}
                                disabled={readOnly}
                                onChange={(event) =>
                                    onChange(event.target.value || null)
                                }
                            >
                                <option value="">No image</option>
                                {design?.images
                                    .filter(
                                        (image) =>
                                            !image.archived ||
                                            image.id === value,
                                    )
                                    .map((image) => (
                                        <option key={image.id} value={image.id}>
                                            {image.name}
                                            {image.archived
                                                ? ' (archived)'
                                                : ''}
                                        </option>
                                    ))}
                            </select>
                        ),
                    },
                    alt: {
                        type: 'text',
                        label: 'Image description (blank if decorative)',
                    },
                },
                defaultProps: {
                    heading: 'Show what you do',
                    body: 'Tell visitors about this part of your business.',
                    assetId: null,
                    alt: null,
                },
                render: ({ heading, body, assetId, alt, puck }) => {
                    const image = design?.images.find(
                        (item) => item.id === assetId,
                    );

                    return (
                        <section className="site-section site-image-text">
                            <div className="site-section-inner">
                                <div>
                                    <h2>{heading}</h2>
                                    {body && <p>{body}</p>}
                                </div>
                                {image ? (
                                    <img
                                        src={image.url}
                                        alt={alt ?? ''}
                                        decoding="async"
                                    />
                                ) : (
                                    puck.isEditing && (
                                        <div className="site-image-placeholder">
                                            Choose an image from the media
                                            library
                                        </div>
                                    )
                                )}
                            </div>
                        </section>
                    );
                },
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
}
