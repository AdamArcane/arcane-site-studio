import type { Config, Slot } from '@puckeditor/core';
import { blockRoot } from './block-presentation';
import type { BlockRoot, StyledBlocks } from './block-presentation';
import { registerOverlayPortal, usePuck } from '@puckeditor/core';
import { Check } from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';
import { CanvasAction, CanvasText, showCanvasCopy } from './canvas-content';
import { BlockPlaceholder } from './block-placeholder';
import { layoutField } from './layout-field';
import { linkField } from './link-field';
import {
    copyFields,
    httpsLink,
    linkFieldSet,
    pageLink,
    phoneLink,
    pictureFields,
    SitePicture,
} from './block-fields';
import type { Copy, LinkItem, Picture } from './block-fields';
import { ProviderEmbed } from './provider-embed';
import type { EmbedType } from './provider-embed';
import {
    defaultSocialLinks,
    socialIconField,
    SocialLinks,
    SocialLinkSummary,
} from './social-links';
import type { SocialLinkItem, SocialLinksProps } from './social-links';
import type { TextCopy } from './text-body';
import type { RenderDesign } from './theme';

type Offer = {
    title: string;
    price: string | null;
    body: string | null;
    url: string | null;
    linkLabel: string | null;
};
type Slide = Picture & { caption: string | null };
type TeamMember = Picture & {
    name: string;
    role: string | null;
    body: string | null;
};
type Quote = { quote: string; name: string; detail: string | null };
type Answer = { question: string; answer: string };
type Business = {
    address: string | null;
    hours: string | null;
    phone: string | null;
    directions: string | null;
};
type Embed = Copy & { url: string | null };
export type ColumnWidth = 'equal' | 'left' | 'right';

type ColumnWidgets = StyledBlocks<{
    Text: TextCopy;
    Image: Slide;
    ButtonGroup: { items: LinkItem[] };
    SocialLinks: SocialLinksProps;
    ClickToCall: { phone: string | null; label: string };
}>;

export type ServicesLayout = 'cards' | 'icons' | 'rows';

export type ExtraBlocks = Omit<ColumnWidgets, 'Text'> & {
    Services: Copy & {
        layout?: ServicesLayout;
        items: (Offer & Picture)[];
    };
    Gallery: Copy & { items: Slide[] };
    Testimonials: Copy & { items: Quote[] };
    Faq: Copy & { items: Answer[] };
    BusinessInfo: Copy & Business;
    Pricing: Copy & { items: Offer[] };
    Team: Copy & { items: TeamMember[] };
    Video: Embed;
    Booking: Embed;
    Map: Embed;
    Columns: {
        width?: ColumnWidth;
        left: Slot<ColumnWidgets>;
        right: Slot<ColumnWidgets>;
    };
};

const text = (label: string) => ({ type: 'text' as const, label });
const textarea = (label: string) => ({ type: 'textarea' as const, label });
const emptyPicture: Picture = { assetId: null, alt: null };
const offerFields = (design?: RenderDesign) => ({
    title: text('Name'),
    body: textarea('Description'),
    price: text('Price'),
    url: linkField('HTTPS link or page path', design),
    linkLabel: text('Link label'),
});
const emptyOffer = {
    title: '',
    body: null,
    price: null,
    url: null,
    linkLabel: null,
};
const widgetLabels = {
    Text: 'Rich text',
    Image: 'Image',
    ButtonGroup: 'Button group',
    SocialLinks: 'Social links',
    ClickToCall: 'Click to call',
};

/** `withPresentation` passes this to every block's render. */
function rootOf(props: object): BlockRoot | undefined {
    return (props as { root?: BlockRoot }).root;
}

function Section({
    root,
    id,
    heading,
    body,
    editing,
    children,
}: Copy & {
    id: string;
    editing: boolean;
    root?: BlockRoot;
    children: ReactNode;
}) {
    return (
        <section {...blockRoot(root, 'site-section')}>
            <div className="site-section-inner">
                <h2 data-part="heading">
                    <CanvasText
                        blockId={id}
                        path="heading"
                        value={heading}
                        editing={editing}
                        label="Heading"
                    />
                </h2>
                {showCanvasCopy(body, editing) && (
                    <p>
                        <CanvasText
                            blockId={id}
                            path="body"
                            value={body}
                            editing={editing}
                            label="Body"
                            multiline
                        />
                    </p>
                )}
                {children}
            </div>
        </section>
    );
}

function BlockCollection({
    id,
    kind,
    empty,
    editing,
    className = 'site-block-grid',
    layout,
    children,
}: {
    id: string;
    kind: ComponentProps<typeof BlockPlaceholder>['kind'];
    empty: boolean;
    editing: boolean;
    className?: string;
    layout?: string;
    children: ReactNode;
}) {
    if (empty) {
        return editing ? <BlockPlaceholder kind={kind} blockId={id} /> : null;
    }

    return (
        <div
            className={className}
            data-layout={layout && layout !== 'cards' ? layout : undefined}
        >
            {children}
        </div>
    );
}

function FeedLink({
    id,
    itemIndex,
    label,
    href,
    editing,
    button,
}: {
    id: string;
    itemIndex?: number;
    label: string;
    href?: string;
    editing: boolean;
    button?: boolean;
}) {
    if (editing) {
        return (
            <CanvasAction
                blockId={id}
                data-part={button ? 'button' : undefined}
                itemIndex={itemIndex}
                className={button ? 'site-button' : 'editor-canvas-text-action'}
                editLabel={`Edit ${button ? 'button' : 'link'}: ${label || 'Untitled'}`}
            >
                {label || 'Add a button label'}
            </CanvasAction>
        );
    }

    return href ? (
        <a
            className={button ? 'site-button' : undefined}
            data-part={button ? 'button' : undefined}
            href={href}
        >
            {label}
        </a>
    ) : null;
}

function OfferGrid({
    id,
    kind,
    items,
    design,
    editing,
    layout = 'cards',
}: {
    id: string;
    kind: 'Services' | 'Pricing';
    layout?: ServicesLayout;
    items: (Offer & Partial<Picture>)[];
    design?: RenderDesign;
    editing: boolean;
}) {
    return (
        <BlockCollection
            id={id}
            kind={kind}
            empty={!items.length}
            editing={editing}
            layout={layout}
        >
            {items.map((item, index) => (
                <article
                    className="site-block-card"
                    data-part="card"
                    key={index}
                >
                    {layout === 'icons' && (
                        <span className="site-offer-marker" aria-hidden="true">
                            <Check size={18} strokeWidth={3} />
                        </span>
                    )}
                    <SitePicture
                        assetId={item.assetId ?? null}
                        alt={item.alt ?? null}
                        design={design}

                        editTarget={
                            editing && kind === 'Services'
                                ? {
                                      blockId: id,
                                      path: `items[${index}].assetId`,
                                  }
                                : undefined
                        }
                    />
                    <h3>
                        <CanvasText
                            blockId={id}
                            path={`items[${index}].title`}
                            value={item.title}
                            editing={editing}
                            label="Name"
                        />
                    </h3>
                    {showCanvasCopy(item.price, editing) && (
                        <strong>
                            <CanvasText
                                blockId={id}
                                path={`items[${index}].price`}
                                value={item.price}
                                editing={editing}
                                label="Price"
                            />
                        </strong>
                    )}
                    {showCanvasCopy(item.body, editing) && (
                        <p>
                            <CanvasText
                                blockId={id}
                                path={`items[${index}].body`}
                                value={item.body}
                                editing={editing}
                                label="Description"
                                multiline
                            />
                        </p>
                    )}
                    {item.url && (
                        <div className="site-content-action">
                            <FeedLink
                                id={id}
                                itemIndex={index}
                                label={item.linkLabel || 'Learn more'}
                                href={pageLink(item.url, design)}
                                editing={editing}
                                button
                            />
                        </div>
                    )}
                </article>
            ))}
        </BlockCollection>
    );
}

function ColumnInsert({ id, slot }: { id: string; slot: 'left' | 'right' }) {
    const { dispatch, getItemById } = usePuck();
    const content: unknown = getItemById(id)?.props[slot];
    const length = Array.isArray(content) ? content.length : 0;
    const menu = (
        <select
            aria-label={`Add widget to ${slot} column`}
            className="site-column-insert"
            ref={(element) =>
                registerOverlayPortal(element, { disableDrag: true })
            }
            value=""
            disabled={length >= 8}
            onClick={(event) => event.stopPropagation()}
            onChange={(event) => {
                if (event.target.value) {
                    dispatch({
                        type: 'insert',
                        componentType: event.target.value,
                        destinationIndex: length,
                        destinationZone: `${id}:${slot}`,
                    });
                }
            }}
        >
            <option value="">Add widget</option>
            {Object.entries(widgetLabels).map(([type, label]) => (
                <option key={type} value={type}>
                    {label}
                </option>
            ))}
        </select>
    );
    return length === 0 ? (
        <BlockPlaceholder kind={slot}>{menu}</BlockPlaceholder>
    ) : (
        menu
    );
}

export function extraBlocks(
    design?: RenderDesign,
): Config<ExtraBlocks>['components'] {
    const picture = pictureFields();
    const caption = { ...picture, caption: text('Caption') };
    const links = {
        type: 'array',
        label: 'Links',
        arrayFields: linkFieldSet(design),
        max: 8,
        defaultItemProps: { label: '', url: '' },
        getItemSummary: (item: LinkItem) => item.label || 'Link',
    } as const;
    const embed = (
        type: EmbedType,
        label: string,
        linkLabel: string,
    ): Config<ExtraBlocks>['components'][EmbedType] => ({
        label,
        fields: { ...copyFields, url: text(linkLabel) },
        defaultProps: { heading: label, body: null, url: null },
        render: ({ id, heading, body, url, puck, ...shared }) => (
            <Section
                root={rootOf(shared)}
                id={id}
                heading={heading}
                body={body}
                editing={puck.isEditing}
            >
                <ProviderEmbed
                    type={type}
                    blockId={id}
                    title={heading}
                    url={url}
                    editing={puck.isEditing}
                />
            </Section>
        ),
    });

    return {
        Services: {
            label: 'Services',
            fields: {
                ...copyFields,
                layout: layoutField('Layout', [
                    { label: 'Cards', value: 'cards', icon: 'cards' },
                    { label: 'Icon list', value: 'icons', icon: 'icons' },
                    { label: 'Alternating rows', value: 'rows', icon: 'rows' },
                ]),
                items: {
                    type: 'array',
                    label: 'Services',
                    arrayFields: { ...offerFields(design), ...picture },
                    defaultItemProps: {
                        ...emptyOffer,
                        title: 'Service name',
                        ...emptyPicture,
                    },
                    max: 12,
                    getItemSummary: (item) => item.title,
                },
            },
            defaultProps: {
                heading: 'Our services',
                body: null,
                layout: 'cards',
                items: [],
            },
            render: ({ id, heading, body, items, layout, puck, ...shared }) => (
                <Section
                    root={rootOf(shared)}
                    id={id}
                    heading={heading}
                    body={body}
                    editing={puck.isEditing}
                >
                    <OfferGrid
                        id={id}
                        kind="Services"
                        layout={layout}
                        items={items}
                        design={design}
                        editing={puck.isEditing}
                    />
                </Section>
            ),
        },
        Gallery: {
            label: 'Gallery',
            fields: {
                ...copyFields,
                items: {
                    type: 'array',
                    label: 'Images',
                    arrayFields: caption,
                    defaultItemProps: { ...emptyPicture, caption: null },
                    max: 24,
                    getItemSummary: (item) =>
                        item.caption || item.alt || 'Image',
                },
            },
            defaultProps: { heading: 'Gallery', body: null, items: [] },
            render: ({ id, heading, body, items, puck, ...shared }) => (
                <Section
                    root={rootOf(shared)}
                    id={id}
                    heading={heading}
                    body={body}
                    editing={puck.isEditing}
                >
                    <BlockCollection
                        id={id}
                        kind="Gallery"
                        empty={!items.length}
                        editing={puck.isEditing}
                        className="site-block-grid site-gallery"
                    >
                        {items.map(
                            (item, index) =>
                                (item.assetId || puck.isEditing) && (
                                    <figure key={index}>
                                        <SitePicture
                                            {...item}
                                            design={design}
                                            editTarget={
                                                puck.isEditing
                                                    ? {
                                                          blockId: id,
                                                          path: `items[${index}].assetId`,
                                                      }
                                                    : undefined
                                            }
                                        />
                                        {showCanvasCopy(
                                            item.caption,
                                            puck.isEditing,
                                        ) && (
                                            <figcaption>
                                                <CanvasText
                                                    blockId={id}
                                                    path={`items[${index}].caption`}
                                                    value={item.caption}
                                                    editing={puck.isEditing}
                                                    label="Caption"
                                                />
                                            </figcaption>
                                        )}
                                    </figure>
                                ),
                        )}
                    </BlockCollection>
                </Section>
            ),
        },
        Testimonials: {
            label: 'Testimonials',
            fields: {
                ...copyFields,
                items: {
                    type: 'array',
                    label: 'Testimonials',
                    arrayFields: {
                        quote: textarea('Quote'),
                        name: text('Attribution'),
                        detail: text('Role or context'),
                    },
                    defaultItemProps: { quote: '', name: '', detail: null },
                    max: 12,
                    getItemSummary: (item) => item.name || 'Testimonial',
                },
            },
            defaultProps: {
                heading: 'What people say',
                body: null,
                items: [],
            },
            render: ({ id, heading, body, items, puck, ...shared }) => (
                <Section
                    root={rootOf(shared)}
                    id={id}
                    heading={heading}
                    body={body}
                    editing={puck.isEditing}
                >
                    <BlockCollection
                        id={id}
                        kind="Testimonials"
                        empty={
                            puck.isEditing
                                ? items.length === 0
                                : !items.some((item) => item.quote || item.name)
                        }
                        editing={puck.isEditing}
                    >
                        {items.map((item, index) => (
                            <figure
                                className="site-block-card"
                                data-part="card"
                                key={index}
                            >
                                <blockquote>
                                    <CanvasText
                                        blockId={id}
                                        path={`items[${index}].quote`}
                                        value={item.quote}
                                        editing={puck.isEditing}
                                        label="Quote"
                                        multiline
                                    />
                                </blockquote>
                                <figcaption>
                                    <strong>
                                        <CanvasText
                                            blockId={id}
                                            path={`items[${index}].name`}
                                            value={item.name}
                                            editing={puck.isEditing}
                                            label="Attribution"
                                        />
                                    </strong>
                                    {showCanvasCopy(
                                        item.detail,
                                        puck.isEditing,
                                    ) && (
                                        <span>
                                            {' '}
                                            ·{' '}
                                            <CanvasText
                                                blockId={id}
                                                path={`items[${index}].detail`}
                                                value={item.detail}
                                                editing={puck.isEditing}
                                                label="Role or context"
                                            />
                                        </span>
                                    )}
                                </figcaption>
                            </figure>
                        ))}
                    </BlockCollection>
                </Section>
            ),
        },
        Faq: {
            label: 'FAQ accordion',
            fields: {
                ...copyFields,
                items: {
                    type: 'array',
                    label: 'Questions',
                    arrayFields: {
                        question: text('Question'),
                        answer: textarea('Answer'),
                    },
                    defaultItemProps: { question: '', answer: '' },
                    max: 16,
                    getItemSummary: (item) => item.question || 'Question',
                },
            },
            defaultProps: {
                heading: 'Frequently asked questions',
                body: null,
                items: [],
            },
            render: ({ id, heading, body, items, puck, ...shared }) => (
                <Section
                    root={rootOf(shared)}
                    id={id}
                    heading={heading}
                    body={body}
                    editing={puck.isEditing}
                >
                    <BlockCollection
                        id={id}
                        kind="Faq"
                        empty={
                            puck.isEditing
                                ? items.length === 0
                                : !items.some(
                                      (item) => item.question || item.answer,
                                  )
                        }
                        editing={puck.isEditing}
                        className="site-faq"
                    >
                        {items.map((item, index) => (
                            <details
                                data-part="card"
                                key={index}
                                open={puck.isEditing || undefined}
                            >
                                <summary
                                    onClick={
                                        puck.isEditing
                                            ? (event) => event.preventDefault()
                                            : undefined
                                    }
                                >
                                    <CanvasText
                                        blockId={id}
                                        path={`items[${index}].question`}
                                        value={item.question}
                                        editing={puck.isEditing}
                                        label="Question"
                                    />
                                </summary>
                                <p>
                                    <CanvasText
                                        blockId={id}
                                        path={`items[${index}].answer`}
                                        value={item.answer}
                                        editing={puck.isEditing}
                                        label="Answer"
                                        multiline
                                    />
                                </p>
                            </details>
                        ))}
                    </BlockCollection>
                </Section>
            ),
        },
        BusinessInfo: {
            label: 'Contact details',
            fields: {
                ...copyFields,
                address: textarea('Address'),
                hours: textarea('Opening hours'),
                phone: text('Phone'),
                directions: text('HTTPS directions link'),
            },
            defaultProps: {
                heading: 'Visit us',
                body: null,
                address: null,
                hours: null,
                phone: null,
                directions: null,
            },
            render: ({
                id,
                heading,
                body,
                address,
                hours,
                phone,
                directions,
                puck,
                ...shared
            }) => (
                <Section
                    root={rootOf(shared)}
                    id={id}
                    heading={heading}
                    body={body}
                    editing={puck.isEditing}
                >
                    <BlockCollection
                        id={id}
                        kind="BusinessInfo"
                        empty={
                            !showCanvasCopy(address, puck.isEditing) &&
                            !showCanvasCopy(hours, puck.isEditing) &&
                            !directions &&
                            !phone
                        }
                        editing={puck.isEditing}
                    >
                        {(showCanvasCopy(address, puck.isEditing) ||
                            directions) && (
                            <div className="site-block-card" data-part="card">
                                <h3>Location</h3>
                                {showCanvasCopy(address, puck.isEditing) && (
                                    <address>
                                        <CanvasText
                                            blockId={id}
                                            path="address"
                                            value={address}
                                            editing={puck.isEditing}
                                            label="Address"
                                            multiline
                                        />
                                    </address>
                                )}
                                {directions && (
                                    <FeedLink
                                        id={id}
                                        label="Get directions"
                                        href={httpsLink(directions)}
                                        editing={puck.isEditing}
                                    />
                                )}
                            </div>
                        )}
                        {showCanvasCopy(hours, puck.isEditing) && (
                            <div className="site-block-card" data-part="card">
                                <h3>Opening hours</h3>
                                <p>
                                    <CanvasText
                                        blockId={id}
                                        path="hours"
                                        value={hours}
                                        editing={puck.isEditing}
                                        label="Opening hours"
                                        multiline
                                    />
                                </p>
                            </div>
                        )}
                        {phone && (
                            <div className="site-block-card" data-part="card">
                                <h3>Phone</h3>
                                <FeedLink
                                    id={id}
                                    label={phone}
                                    href={phoneLink(phone)}
                                    editing={puck.isEditing}
                                />
                            </div>
                        )}
                    </BlockCollection>
                </Section>
            ),
        },
        Pricing: {
            label: 'Pricing',
            fields: {
                ...copyFields,
                items: {
                    type: 'array',
                    label: 'Plans',
                    arrayFields: offerFields(design),
                    defaultItemProps: { ...emptyOffer, title: 'Plan name' },
                    max: 8,
                    getItemSummary: (item) => item.title,
                },
            },
            defaultProps: { heading: 'Pricing', body: null, items: [] },
            render: ({ id, heading, body, items, puck, ...shared }) => (
                <Section
                    root={rootOf(shared)}
                    id={id}
                    heading={heading}
                    body={body}
                    editing={puck.isEditing}
                >
                    <OfferGrid
                        id={id}
                        kind="Pricing"
                        items={items}
                        design={design}
                        editing={puck.isEditing}
                    />
                </Section>
            ),
        },
        Team: {
            label: 'Team',
            fields: {
                ...copyFields,
                items: {
                    type: 'array',
                    label: 'Team members',
                    arrayFields: {
                        name: text('Name'),
                        role: text('Role'),
                        body: textarea('Bio'),
                        ...picture,
                    },
                    defaultItemProps: {
                        name: '',
                        role: null,
                        body: null,
                        ...emptyPicture,
                    },
                    max: 12,
                    getItemSummary: (item) => item.name || 'Team member',
                },
            },
            defaultProps: { heading: 'Meet the team', body: null, items: [] },
            render: ({ id, heading, body, items, puck, ...shared }) => (
                <Section
                    root={rootOf(shared)}
                    id={id}
                    heading={heading}
                    body={body}
                    editing={puck.isEditing}
                >
                    <BlockCollection
                        id={id}
                        kind="Team"
                        empty={
                            puck.isEditing
                                ? items.length === 0
                                : !items.some(
                                      (item) =>
                                          item.name ||
                                          item.assetId ||
                                          item.role ||
                                          item.body,
                                  )
                        }
                        editing={puck.isEditing}
                    >
                        {items.map((item, index) => (
                            <article
                                className="site-block-card"
                                data-part="card"
                                key={index}
                            >
                                <SitePicture
                                    {...item}
                                    design={design}
                                    editTarget={
                                        puck.isEditing
                                            ? {
                                                  blockId: id,
                                                  path: `items[${index}].assetId`,
                                              }
                                            : undefined
                                    }
                                />
                                <h3>
                                    <CanvasText
                                        blockId={id}
                                        path={`items[${index}].name`}
                                        value={item.name}
                                        editing={puck.isEditing}
                                        label="Name"
                                    />
                                </h3>
                                {showCanvasCopy(item.role, puck.isEditing) && (
                                    <strong>
                                        <CanvasText
                                            blockId={id}
                                            path={`items[${index}].role`}
                                            value={item.role}
                                            editing={puck.isEditing}
                                            label="Role"
                                        />
                                    </strong>
                                )}
                                {showCanvasCopy(item.body, puck.isEditing) && (
                                    <p>
                                        <CanvasText
                                            blockId={id}
                                            path={`items[${index}].body`}
                                            value={item.body}
                                            editing={puck.isEditing}
                                            label="Bio"
                                            multiline
                                        />
                                    </p>
                                )}
                            </article>
                        ))}
                    </BlockCollection>
                </Section>
            ),
        },
        Image: {
            label: 'Image',
            fields: caption,
            defaultProps: { ...emptyPicture, caption: null },
            render: ({ id, assetId, alt, caption, puck, ...shared }) => (
                <figure
                    {...blockRoot(
                        rootOf(shared),
                        'site-widget site-widget-image',
                    )}
                >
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
                    {showCanvasCopy(caption, puck.isEditing) && (
                        <figcaption>
                            <CanvasText
                                blockId={id}
                                path="caption"
                                value={caption}
                                editing={puck.isEditing}
                                label="Caption"
                            />
                        </figcaption>
                    )}
                </figure>
            ),
        },
        ButtonGroup: {
            label: 'Button group',
            fields: { items: links },
            defaultProps: { items: [] },
            render: ({ id, items, puck, ...shared }) => (
                <div
                    {...blockRoot(
                        rootOf(shared),
                        'site-widget site-widget-links',
                    )}
                >
                    {items.map((item, index) => (
                        <FeedLink
                            id={id}
                            key={index}
                            itemIndex={index}
                            label={item.label}
                            href={pageLink(item.url, design)}
                            editing={puck.isEditing}
                            button
                        />
                    ))}
                    {puck.isEditing &&
                        !items.some(
                            (item) => item.label && pageLink(item.url, design),
                        ) && (
                            <BlockPlaceholder kind="ButtonGroup" blockId={id} />
                        )}
                </div>
            ),
        },
        SocialLinks: {
            label: 'Social links',
            fields: {
                items: {
                    ...links,
                    arrayFields: {
                        ...linkFieldSet(design),
                        url: text('Profile URL (blank to hide)'),
                        icon: socialIconField,
                    },
                    defaultItemProps: { label: '', url: null },
                    getItemSummary: (item: SocialLinkItem) => (
                        <SocialLinkSummary item={item} />
                    ),
                },
            },
            defaultProps: { items: defaultSocialLinks() },
            render: ({ id, puck, ...props }) => (
                <SocialLinks
                    {...props}
                    root={rootOf(props)}
                    blockId={id}
                    design={design}
                    editing={puck.isEditing}
                />
            ),
        },
        ClickToCall: {
            label: 'Click to call',
            fields: { phone: text('Phone'), label: text('Button label') },
            defaultProps: { phone: null, label: 'Call us' },
            render: ({ id, phone, label, puck, ...shared }) => (
                <div {...blockRoot(rootOf(shared), 'site-widget')}>
                    {puck.isEditing && !phoneLink(phone) ? (
                        <BlockPlaceholder kind="ClickToCall" blockId={id} />
                    ) : (
                        <FeedLink
                            id={id}
                            label={label}
                            href={phoneLink(phone)}
                            editing={puck.isEditing}
                            button
                        />
                    )}
                </div>
            ),
        },
        Video: embed('Video', 'Video', 'YouTube or Vimeo link'),
        Booking: embed('Booking', 'Calendly', 'Calendly scheduling link'),
        Map: embed('Map', 'Map', 'Google Maps embed URL'),
        Columns: {
            label: 'Two columns',
            fields: {
                left: { type: 'slot', allow: Object.keys(widgetLabels) },
                right: { type: 'slot', allow: Object.keys(widgetLabels) },
            },
            defaultProps: { width: 'equal', left: [], right: [] },
            render: ({
                id,
                width = 'equal',
                left: Left,
                right: Right,
                puck,
                ...shared
            }) => (
                <section
                    {...blockRoot(rootOf(shared), 'site-section site-columns')}
                >
                    <div
                        className="site-section-inner site-column-grid"
                        data-width={width}
                    >
                        <div>
                            <Left minEmptyHeight={70} />
                            {puck.isEditing && (
                                <ColumnInsert id={id} slot="left" />
                            )}
                        </div>
                        <div>
                            <Right minEmptyHeight={70} />
                            {puck.isEditing && (
                                <ColumnInsert id={id} slot="right" />
                            )}
                        </div>
                    </div>
                </section>
            ),
        },
    };
}
