import type { ReactNode } from 'react';
import { RichTextMenu } from '@puckeditor/core';
import type { Config, CustomField, Data } from '@puckeditor/core';
import { ChosenIcon, IconPicker } from '@/components/icon-picker';
import type { LucideIconSelection } from '@/components/icon-picker';
import { Button } from '@/components/ui/button';
import { CanvasAction, CanvasText, showCanvasCopy } from './canvas-content';
import { BlockPlaceholder } from './block-placeholder';
import {
    copyFields,
    pageLink,
    pictureFields,
    SitePicture,
} from './block-fields';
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
import type { TextCopy } from './text-body';
import './site.css';
import './block-appearance.css';

type Sections = StyledBlocks<
    ExtraBlocks & {
        Hero: Copy;
        Text: TextCopy;
        ContactForm: Copy & {
            confirmation?: boolean;
            confirmationMessage?: string | null;
            confirmationSignOff?: string | null;
        };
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

function InlineTextBodyMenu() {
    return (
        <div className="editor-inline-formatting">
            <RichTextMenu>
                <RichTextMenu.Group>
                    <RichTextMenu.Bold />
                    <RichTextMenu.Italic />
                </RichTextMenu.Group>
                <RichTextMenu.Group>
                    <RichTextMenu.BulletList />
                    <RichTextMenu.OrderedList />
                </RichTextMenu.Group>
            </RichTextMenu>
        </div>
    );
}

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
                fields: copyFields,
                defaultProps: {
                    heading: 'Tell your story',
                    body: null,
                },
                render: ({ id, heading, body, puck }) => (
                    <section className="site-section site-hero">
                        <div className="site-section-inner">
                            <h1>
                                <CanvasText
                                    blockId={id}
                                    path="heading"
                                    value={heading}
                                    editing={puck.isEditing}
                                    label="Hero heading"
                                />
                            </h1>
                            {showCanvasCopy(body, puck.isEditing) ? (
                                <p>
                                    <CanvasText
                                        blockId={id}
                                        path="body"
                                        value={body}
                                        editing={puck.isEditing}
                                        label="Hero body"
                                        multiline
                                    />
                                </p>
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
                label: 'Rich text',
                fields: {
                    heading: copyFields.heading,
                    body: { type: 'textarea', visible: false },
                    bodyHtml: {
                        type: 'richtext',
                        label: 'Body',
                        contentEditable: true,
                        renderInlineMenu: InlineTextBodyMenu,
                        options: {
                            blockquote: false,
                            code: false,
                            codeBlock: false,
                            heading: false,
                            horizontalRule: false,
                            link: false,
                            textAlign: false,
                        },
                    },
                },
                defaultProps: {
                    heading: 'About us',
                    body: null,
                    bodyHtml: null,
                },
                render: ({ id, heading, body, bodyHtml, puck }) => (
                    <section className="site-section">
                        <div className="site-section-inner">
                            <h2>
                                <CanvasText
                                    blockId={id}
                                    path="heading"
                                    value={heading}
                                    editing={puck.isEditing}
                                    label="Rich text heading"
                                />
                            </h2>
                            {bodyHtml ? (
                                <div
                                    className="site-rich-text"
                                    role={puck.isEditing ? 'group' : undefined}
                                    aria-label={
                                        puck.isEditing
                                            ? 'Rich text body'
                                            : undefined
                                    }
                                >
                                    {bodyHtml}
                                </div>
                            ) : body ? (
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
                    ...copyFields,
                    confirmation: {
                        type: 'radio',
                        label: design?.confirmationsNeedPlus
                            ? 'Email visitors a confirmation (needs Plus)'
                            : 'Email visitors a confirmation',
                        options: [
                            { label: 'Off', value: false },
                            { label: 'On', value: true },
                        ],
                    },
                    confirmationMessage: {
                        type: 'textarea',
                        label: 'Confirmation message (blank for the standard one)',
                    },
                    confirmationSignOff: {
                        type: 'text',
                        label: 'Sign-off (blank for the website name). Replies go to your contact inbox address.',
                    },
                },
                defaultProps: {
                    heading: 'Get in touch',
                    body: null,
                    confirmation: false,
                },
                render: ({ id, heading, body, puck }) => (
                    <section className="site-section">
                        <div className="site-section-inner">
                            <h2>
                                <CanvasText
                                    blockId={id}
                                    path="heading"
                                    value={heading}
                                    editing={puck.isEditing}
                                    label="Contact form heading"
                                />
                            </h2>
                            {showCanvasCopy(body, puck.isEditing) ? (
                                <p>
                                    <CanvasText
                                        blockId={id}
                                        path="body"
                                        value={body}
                                        editing={puck.isEditing}
                                        label="Contact form body"
                                        multiline
                                    />
                                </p>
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
                    ...copyFields,
                    ...pictureFields(),
                },
                defaultProps: {
                    heading: 'Show what you do',
                    body: null,
                    assetId: null,
                    alt: null,
                },
                render: ({ id, heading, body, assetId, alt, puck }) => (
                    <section className="site-section site-image-text">
                        <div className="site-section-inner">
                            <div className="site-image-text-copy">
                                <h2>
                                    <CanvasText
                                        blockId={id}
                                        path="heading"
                                        value={heading}
                                        editing={puck.isEditing}
                                        label="Image and text heading"
                                    />
                                </h2>
                                {showCanvasCopy(body, puck.isEditing) && (
                                    <p>
                                        <CanvasText
                                            blockId={id}
                                            path="body"
                                            value={body}
                                            editing={puck.isEditing}
                                            label="Image and text body"
                                            multiline
                                        />
                                    </p>
                                )}
                            </div>
                            <SitePicture
                                assetId={assetId}
                                alt={alt}
                                design={design}
                                editTarget={
                                    puck.isEditing
                                        ? { blockId: id, path: 'assetId' }
                                        : undefined
                                }
                            />
                        </div>
                    </section>
                ),
            },
            CallToAction: {
                label: 'Call to action',
                fields: {
                    ...copyFields,
                    linkLabel: {
                        type: 'text',
                        label: 'Button label',
                    },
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
                    const buttonContent = (
                        <>
                            <ChosenIcon
                                value={linkIcon ?? undefined}
                                size={18}
                                fallback={null}
                            />
                            <span>{linkLabel}</span>
                        </>
                    );

                    return (
                        <section
                            className="site-section site-cta"
                            style={appearanceVariables(
                                'CallToAction',
                                ctaStyle,
                            )}
                        >
                            <div className="site-section-inner">
                                <h2>
                                    <CanvasText
                                        blockId={id}
                                        path="heading"
                                        value={heading}
                                        editing={puck.isEditing}
                                        label="Call to action heading"
                                    />
                                </h2>
                                {showCanvasCopy(body, puck.isEditing) ? (
                                    <p>
                                        <CanvasText
                                            blockId={id}
                                            path="body"
                                            value={body}
                                            editing={puck.isEditing}
                                            label="Call to action body"
                                            multiline
                                        />
                                    </p>
                                ) : (
                                    puck.isEditing && (
                                        <BlockPlaceholder
                                            kind="CallToAction"
                                            blockId={id}
                                        />
                                    )
                                )}
                                <div className="site-cta-action">
                                    {puck.isEditing ? (
                                        <CanvasAction
                                            blockId={id}
                                            className="site-button"
                                            editLabel={`Edit button: ${linkLabel}`}
                                        >
                                            {buttonContent}
                                        </CanvasAction>
                                    ) : (
                                        <a
                                            className="site-button"
                                            href={pageLink(linkUrl, design)}
                                        >
                                            {buttonContent}
                                        </a>
                                    )}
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
