import type { Config, Data } from '@puckeditor/core';
import { httpsLink, pictureFields } from './block-fields';
import type { Copy } from './block-fields';
import { extraBlocks } from './extra-blocks';
import type { ExtraBlocks } from './extra-blocks';
import { ContactForm } from './contact-form';
import { SiteFooter, SiteHeader } from './site-chrome';
import { themeStyle } from './theme';
import type { RenderDesign } from './theme';
import './site.css';

type Sections = ExtraBlocks & {
    Hero: Copy;
    Text: Copy;
    ContactForm: Copy;
    ImageText: Copy & { assetId: string | null; alt: string | null };
    CallToAction: Copy & { linkLabel: string; linkUrl: string };
};

export type BuilderDocument = Data<Sections>;

export function builderConfig(design?: RenderDesign): Config<Sections> {
    return {
        root: {
            fields: {},
            render: ({ children, puck }) => (
                <div
                    className="site-theme"
                    style={design && themeStyle(design.theme)}
                >
                    {design?.chrome && (
                        <SiteHeader
                            chrome={design.chrome}
                            design={design}
                            editing={puck.isEditing}
                        />
                    )}
                    {children}
                    {design?.chrome && (
                        <SiteFooter
                            chrome={design.chrome}
                            design={design}
                            editing={puck.isEditing}
                        />
                    )}
                </div>
            ),
        },
        categories: {
            sections: {
                title: 'Sections',
                components: [
                    'Hero',
                    'Text',
                    'ImageText',
                    'Services',
                    'Gallery',
                    'Testimonials',
                    'Faq',
                    'BusinessInfo',
                    'Pricing',
                    'Team',
                    'ContactForm',
                    'CallToAction',
                ],
            },
            widgets: {
                title: 'Widgets',
                components: [
                    'Image',
                    'ButtonGroup',
                    'SocialLinks',
                    'ClickToCall',
                ],
            },
            embeds: {
                title: 'Embeds',
                components: ['Video', 'Booking', 'Map'],
            },
            layouts: { title: 'Layout', components: ['Columns'] },
        },
        components: {
            ...extraBlocks(design),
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
                    ...pictureFields(design),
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
