import type { ReactNode } from 'react';
import type { Config, CustomField, Data } from '@puckeditor/core';
import { ChosenIcon, IconPicker } from '@/components/icon-picker';
import type { LucideIconSelection } from '@/components/icon-picker';
import { Button } from '@/components/ui/button';
import { BlockPlaceholder } from './block-placeholder';
import { pageLink, pictureFields } from './block-fields';
import { PresentedBlock } from './block-presentation';
import type { BlockPresentation, StyledBlocks } from './block-presentation';
import type { Copy } from './block-fields';
import { extraBlocks } from './extra-blocks';
import type { ExtraBlocks } from './extra-blocks';
import { ContactForm } from './contact-form';
import { appearanceVariables } from './appearance';
import type { Appearance } from './appearance';
import { SiteFooter, SiteHeader } from './site-chrome';
import { themeStyle } from './theme';
import type { RenderDesign } from './theme';
import './site.css';
import './block-appearance.css';

type Sections = StyledBlocks<
    ExtraBlocks & {
        Hero: Copy;
        Text: Copy;
        ContactForm: Copy;
        ImageText: Copy & { assetId: string | null; alt: string | null };
        CallToAction: Copy & {
            linkLabel: string;
            linkUrl: string;
            linkIcon?: LucideIconSelection | null;
            ctaStyle?: Appearance | null;
        };
    }
>;

export type BuilderDocument = Data<Sections>;

const linkIconLabel = 'Button icon';

const linkIconField: CustomField<LucideIconSelection | null | undefined> = {
    type: 'custom',
    label: linkIconLabel,
    render: ({ value, onChange, readOnly }) => (
        <fieldset className="grid min-w-0 gap-2">
            <legend className="mb-2 text-sm font-medium">
                {linkIconLabel}
            </legend>
            {value && (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="w-fit"
                    disabled={readOnly}
                    onClick={() => onChange(null)}
                >
                    <ChosenIcon value={value} size={16} fallback={null} />
                    Remove icon
                </Button>
            )}
            <IconPicker
                value={value ?? undefined}
                onChange={onChange}
                disabled={readOnly}
            />
        </fieldset>
    ),
};

export function builderConfig(design?: RenderDesign): Config<Sections> {
    const config: Config<Sections> = {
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
                    body: null,
                },
                render: ({ id, heading, body, puck }) => (
                    <section className="site-section site-hero">
                        <div className="site-section-inner">
                            <h1>{heading}</h1>
                            {body ? (
                                <p>{body}</p>
                            ) : (
                                puck.isEditing && (
                                    <BlockPlaceholder
                                        kind="Hero"
                                        blockId={id}
                                    />
                                )
                            )}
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
                    body: null,
                },
                render: ({ id, heading, body, puck }) => (
                    <section className="site-section">
                        <div className="site-section-inner">
                            <h2>{heading}</h2>
                            {body ? (
                                <p>{body}</p>
                            ) : (
                                puck.isEditing && (
                                    <BlockPlaceholder
                                        kind="Text"
                                        blockId={id}
                                    />
                                )
                            )}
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
                render: ({ id, heading, body, puck }) => (
                    <section className="site-section">
                        <div className="site-section-inner">
                            <h2>{heading}</h2>
                            {body ? (
                                <p>{body}</p>
                            ) : (
                                puck.isEditing && (
                                    <BlockPlaceholder
                                        kind="ContactForm"
                                        blockId={id}
                                    />
                                )
                            )}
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
                    body: null,
                    assetId: null,
                    alt: null,
                },
                render: ({ id, heading, body, assetId, alt, puck }) => {
                    const image = design?.images.find(
                        (item) => item.id === assetId,
                    );

                    return (
                        <section className="site-section site-image-text">
                            <div className="site-section-inner">
                                <div className="site-image-text-copy">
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
                                        <BlockPlaceholder
                                            kind="Image"
                                            blockId={id}
                                            image
                                        />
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
                    linkUrl: {
                        type: 'text',
                        label: 'Button URL or section anchor',
                    },
                    linkIcon: linkIconField,
                },
                defaultProps: {
                    heading: 'Ready to get started?',
                    body: null,
                    linkLabel: 'Learn more',
                    linkUrl: 'https://example.com/',
                },
                render: ({
                    id,
                    heading,
                    body,
                    linkLabel,
                    linkUrl,
                    linkIcon,
                    ctaStyle,
                    puck,
                }) => {
                    const Tag = puck.isEditing ? 'span' : 'a';

                    return (
                        <section
                            className="site-section site-cta"
                            style={appearanceVariables(
                                'CallToAction',
                                ctaStyle,
                            )}
                        >
                            <div className="site-section-inner">
                                <h2>{heading}</h2>
                                {body ? (
                                    <p>{body}</p>
                                ) : (
                                    puck.isEditing && (
                                        <BlockPlaceholder
                                            kind="CallToAction"
                                            blockId={id}
                                        />
                                    )
                                )}
                                <div className="site-cta-action">
                                    <Tag
                                        className="site-button"
                                        href={
                                            puck.isEditing
                                                ? undefined
                                                : pageLink(linkUrl, design)
                                        }
                                    >
                                        <ChosenIcon
                                            value={linkIcon ?? undefined}
                                            size={18}
                                            fallback={null}
                                        />
                                        <span>{linkLabel}</span>
                                    </Tag>
                                </div>
                            </div>
                        </section>
                    );
                },
            },
        },
    };
    function decorate<K extends keyof Sections>(key: K) {
        config.components[key] = withPresentation(key, config.components[key]);
    }

    (Object.keys(config.components) as (keyof Sections)[]).forEach(decorate);
    return config;
}

type SharedRenderProps = {
    presentation?: BlockPresentation;
    contentStyle?: Appearance | null;
    puck: { isEditing: boolean };
};

function withPresentation<T extends { render: (props: never) => ReactNode }>(
    type: keyof Sections,
    component: T,
): T {
    // Puck adds these shared props and this wrapper forwards every block-specific prop as well.
    const render = component.render as (props: SharedRenderProps) => ReactNode;

    return {
        ...component,
        render: (props: SharedRenderProps) => (
            <PresentedBlock
                value={props.presentation}
                type={type}
                contentStyle={props.contentStyle}
                editing={props.puck.isEditing}
            >
                {render(props)}
            </PresentedBlock>
        ),
    };
}
