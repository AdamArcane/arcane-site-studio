import { layoutField } from './layout-field';
import { linkField } from './link-field';
import { useContext, useMemo } from 'react';
import type { ReactNode } from 'react';
import { RichTextMenu, usePuck } from '@puckeditor/core';
import type { Config, CustomField, Data, Fields } from '@puckeditor/core';
import { ChosenIcon, IconPicker } from '@/components/icon-picker';
import type { LucideIconSelection } from '@/components/icon-picker';
import { Button } from '@/components/ui/button';
import { CanvasAction, CanvasText, showCanvasCopy } from './canvas-content';
import { useSiteImage } from './site-media';
import { BlockPlaceholder } from './block-placeholder';
import { RichTextBodyMenu, richTextLinkSelector } from './rich-text-link';
import { isLinkTarget } from './rich-text-links';
import {
    copyFields,
    pageLink,
    pictureFields,
    SitePicture,
} from './block-fields';
import {
    blockNames,
    blockRoot,
    PresentedBlock,
    PublishedDesign,
    RhythmContext,
} from './block-presentation';
import type {
    BlockPresentation,
    BlockRoot,
    StyledBlocks,
} from './block-presentation';
import type { Copy, Picture } from './block-fields';
import { extraBlocks } from './extra-blocks';
import type { ExtraBlocks } from './extra-blocks';
import { ContactForm } from './contact-form';
import { appearanceVariables } from './appearance';
import type { Appearance } from './appearance';
import { SiteFooter, SiteHeader } from './site-chrome';
import { themeStyle, tintedBlockIds } from './theme';
import type { RenderDesign, SiteTheme } from './theme';
import type { TextCopy } from './text-body';
import './site.css';
import './block-appearance.css';

type Sections = StyledBlocks<
    ExtraBlocks & {
        Hero: Copy & HeroOptions & Partial<Picture>;
        Text: TextCopy & { layout?: TextLayout };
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

export type HeroLayout = 'split' | 'centered' | 'image';
export type TextLayout = 'default' | 'centered' | 'columns';

type HeroOptions = {
    layout?: HeroLayout;
    eyebrow?: string | null;
    linkLabel?: string | null;
    linkUrl?: string | null;
    secondaryLabel?: string | null;
    secondaryUrl?: string | null;
};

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

function HeroBackdrop({
    assetId,
    alt,
    design,
}: Picture & { design?: RenderDesign }) {
    const image = useSiteImage(assetId, design);

    return (
        image && (
            <img
                className="site-hero-backdrop"
                src={image.url}
                alt={alt ?? ''}
                fetchPriority="high"
                decoding="async"
            />
        )
    );
}

/** A split hero without a picture collapses to one column once published. */
function HeroPicture({
    assetId,
    alt,
    design,
    editTarget,
}: Picture & {
    design?: RenderDesign;
    editTarget?: Parameters<typeof SitePicture>[0]['editTarget'];
}) {
    const image = useSiteImage(assetId, design);
    if (!image && !editTarget) {
        return null;
    }

    return (
        <div className="site-hero-picture">
            <SitePicture
                assetId={assetId}
                alt={alt}
                design={design}
                editTarget={editTarget}
                eager
            />
        </div>
    );
}

/**
 * Pass the page's document wherever it is only rendered, so alternating
 * section backgrounds can be worked out. The editor reads it from Puck instead.
 */
export function builderConfig(
    design?: RenderDesign,
    document?: BuilderDocument,
): Config<Sections> {
    const tinted =
        design && document
            ? tintedBlockIds(document.content as never, design.theme)
            : new Set<string>();
    const config: Config<Sections> = {
        root: {
            fields: {},
            render: ({ children, puck }) => {
                const page = (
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
                );

                if (!design) {
                    return page;
                }

                return puck.isEditing ? (
                    <EditorRhythm theme={design.theme}>{page}</EditorRhythm>
                ) : (
                    <PublishedDesign.Provider value={design}>
                        <RhythmContext.Provider value={tinted}>
                            {page}
                        </RhythmContext.Provider>
                    </PublishedDesign.Provider>
                );
            },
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
                    layout: layoutField('Layout', [
                        {
                            label: 'Image beside text',
                            value: 'split',
                            icon: 'split',
                        },
                        {
                            label: 'Centered',
                            value: 'centered',
                            icon: 'centered',
                        },
                        {
                            label: 'Full-width image',
                            value: 'image',
                            icon: 'image',
                        },
                    ]),
                    eyebrow: {
                        type: 'text',
                        label: 'Small label above heading',
                    },
                    ...copyFields,
                    // Saved Heroes may omit the picture, which the field's type does not allow.
                    ...(pictureFields() as unknown as Fields<Partial<Picture>>),
                    linkLabel: { type: 'text', label: 'Main button label' },
                    linkUrl: linkField(
                        'Main button URL, page path, or anchor',
                        design,
                    ) as unknown as CustomField<string | null | undefined>,
                    secondaryLabel: {
                        type: 'text',
                        label: 'Second button label',
                    },
                    secondaryUrl: linkField(
                        'Second button URL, page path, or anchor',
                        design,
                    ) as unknown as CustomField<string | null | undefined>,
                },
                defaultProps: {
                    layout: 'split',
                    eyebrow: null,
                    heading: 'Tell your story',
                    body: null,
                    assetId: null,
                    alt: null,
                    linkLabel: null,
                    linkUrl: null,
                    secondaryLabel: null,
                    secondaryUrl: null,
                },
                render: ({
                    id,
                    layout,
                    eyebrow,
                    heading,
                    body,
                    assetId,
                    alt,
                    linkLabel,
                    linkUrl,
                    secondaryLabel,
                    secondaryUrl,
                    puck,
                    ...shared
                }) => {
                    const mode: HeroLayout =
                        layout === 'split' || layout === 'image'
                            ? layout
                            : 'centered';
                    const actions = [
                        [linkLabel, linkUrl, 'site-button'],
                        [
                            secondaryLabel,
                            secondaryUrl,
                            'site-button site-button-secondary',
                        ],
                    ].filter(
                        (action): action is [string, string | null, string] =>
                            Boolean(action[0]),
                    );

                    return (
                        <section
                            {...blockRoot(
                                rootOf(shared),
                                'site-section site-hero',
                            )}
                            data-hero-layout={mode}
                        >
                            {mode === 'image' && (
                                <HeroBackdrop
                                    assetId={assetId ?? null}
                                    alt={alt ?? null}
                                    design={design}
                                />
                            )}
                            <div className="site-section-inner site-hero-inner">
                                <div className="site-hero-copy">
                                    {eyebrow && (
                                        <p className="site-eyebrow">
                                            <CanvasText
                                                blockId={id}
                                                path="eyebrow"
                                                value={eyebrow}
                                                editing={puck.isEditing}
                                                label="Hero label"
                                            />
                                        </p>
                                    )}
                                    <h1 data-part="heading">
                                        <CanvasText
                                            blockId={id}
                                            path="heading"
                                            value={heading}
                                            editing={puck.isEditing}
                                            label="Hero heading"
                                        />
                                    </h1>
                                    {showCanvasCopy(body, puck.isEditing) ? (
                                        <p className="site-hero-body">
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
                                    {actions.length > 0 && (
                                        <div className="site-hero-actions">
                                            {actions.map(
                                                ([label, url, className]) =>
                                                    puck.isEditing ? (
                                                        <CanvasAction
                                                            key={className}
                                                            data-part="button"
                                                            blockId={id}
                                                            className={
                                                                className
                                                            }
                                                            editLabel={`Edit button: ${label}`}
                                                        >
                                                            {label}
                                                        </CanvasAction>
                                                    ) : (
                                                        <a
                                                            key={className}
                                                            data-part="button"
                                                            className={
                                                                className
                                                            }
                                                            href={pageLink(
                                                                url,
                                                                design,
                                                            )}
                                                        >
                                                            {label}
                                                        </a>
                                                    ),
                                            )}
                                        </div>
                                    )}
                                </div>
                                {mode === 'split' && (
                                    <HeroPicture
                                        assetId={assetId ?? null}
                                        alt={alt ?? null}
                                        design={design}
                                        editTarget={
                                            puck.isEditing
                                                ? {
                                                      blockId: id,
                                                      path: 'assetId',
                                                  }
                                                : undefined
                                        }
                                    />
                                )}
                            </div>
                        </section>
                    );
                },
            },
            Text: {
                label: 'Rich text',
                fields: {
                    layout: layoutField('Layout', [
                        {
                            label: 'Left aligned',
                            value: 'default',
                            icon: 'default',
                        },
                        {
                            label: 'Centered',
                            value: 'centered',
                            icon: 'centered',
                        },
                        {
                            label: 'Two columns',
                            value: 'columns',
                            icon: 'columns',
                        },
                    ]),
                    heading: copyFields.heading,
                    body: { type: 'textarea', visible: false },
                    bodyHtml: {
                        type: 'richtext',
                        label: 'Body',
                        contentEditable: true,
                        // Leaves room for the link form under the toolbar.
                        initialHeight: 260,
                        renderInlineMenu: InlineTextBodyMenu,
                        renderMenu: RichTextBodyMenu,
                        tiptap: { selector: richTextLinkSelector },
                        options: {
                            blockquote: false,
                            code: false,
                            codeBlock: false,
                            heading: false,
                            horizontalRule: false,
                            // Links keep only an href, checked by the same rule the server applies.
                            link: {
                                autolink: false,
                                linkOnPaste: false,
                                openOnClick: false,
                                HTMLAttributes: {
                                    target: null,
                                    rel: null,
                                    class: null,
                                },
                                isAllowedUri: (url) => isLinkTarget(url),
                            },
                            textAlign: false,
                        },
                    },
                },
                defaultProps: {
                    layout: 'default',
                    heading: 'About us',
                    body: null,
                    bodyHtml: null,
                },
                render: ({
                    id,
                    layout,
                    heading,
                    body,
                    bodyHtml,
                    puck,
                    ...shared
                }) => (
                    <section
                        {...blockRoot(rootOf(shared), 'site-section')}
                        data-text-layout={
                            layout && layout !== 'default' ? layout : undefined
                        }
                    >
                        <div className="site-section-inner">
                            {(heading || puck.isEditing) && (
                                <h2 data-part="heading">
                                    <CanvasText
                                        blockId={id}
                                        path="heading"
                                        value={heading}
                                        editing={puck.isEditing}
                                        label="Rich text heading (optional)"
                                    />
                                </h2>
                            )}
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
                render: ({ id, heading, body, puck, ...shared }) => (
                    <section {...blockRoot(rootOf(shared), 'site-section')}>
                        <div className="site-section-inner">
                            <h2 data-part="heading">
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
                render: ({
                    id,
                    heading,
                    body,
                    assetId,
                    alt,
                    puck,
                    ...shared
                }) => (
                    <section
                        {...blockRoot(
                            rootOf(shared),
                            'site-section site-image-text',
                        )}
                    >
                        <div className="site-section-inner">
                            <div className="site-image-text-copy">
                                <h2 data-part="heading">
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
                    linkUrl: linkField(
                        'Button URL or section anchor',
                        design,
                        '',
                    ),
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
                    ...shared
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
                            {...blockRoot(
                                rootOf(shared),
                                'site-section site-cta',
                            )}
                            style={appearanceVariables(
                                'CallToAction',
                                ctaStyle,
                            )}
                        >
                            <div className="site-section-inner">
                                <h2 data-part="heading">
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
                                            data-part="button"
                                            blockId={id}
                                            className="site-button"
                                            editLabel={`Edit button: ${linkLabel}`}
                                        >
                                            {buttonContent}
                                        </CanvasAction>
                                    ) : (
                                        <a
                                            className="site-button"
                                            data-part="button"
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
    id: string;
    presentation?: BlockPresentation;
    contentStyle?: Appearance | null;
    root?: BlockRoot;
    puck: { isEditing: boolean };
};

/** `withPresentation` passes this to every block's render. */
function rootOf(props: object): BlockRoot | undefined {
    return (props as { root?: BlockRoot }).root;
}

function withPresentation<T extends { render: (props: never) => ReactNode }>(
    type: keyof Sections,
    component: T,
): T {
    // Puck adds these shared props and this wrapper forwards every block-specific prop as well.
    const render = component.render as (props: SharedRenderProps) => ReactNode;

    return {
        ...component,
        render: (props: SharedRenderProps) => (
            <RhythmBlock type={type} props={props}>
                {render({
                    ...props,
                    root: {
                        name: blockNames[type],
                        classes: props.presentation?.classes,
                    },
                })}
            </RhythmBlock>
        ),
    };
}

function RhythmBlock({
    type,
    props,
    children,
}: {
    type: keyof Sections;
    props: SharedRenderProps;
    children: ReactNode;
}) {
    const tinted = useContext(RhythmContext).has(props.id);

    return (
        <PresentedBlock
            value={
                tinted
                    ? { ...props.presentation, tone: 'tint' }
                    : props.presentation
            }
            type={type}
            contentStyle={props.contentStyle}
            editing={props.puck.isEditing}
        >
            {children}
        </PresentedBlock>
    );
}

/** In the editor the page changes as the owner edits, so read it from Puck. */
function EditorRhythm({
    theme,
    children,
}: {
    theme: SiteTheme;
    children: ReactNode;
}) {
    const { appState } = usePuck();
    const tinted = useMemo(
        () => tintedBlockIds(appState.data.content as never, theme),
        [appState.data.content, theme],
    );

    return (
        <RhythmContext.Provider value={tinted}>
            {children}
        </RhythmContext.Provider>
    );
}
