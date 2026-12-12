import type { Config, Slot } from '@puckeditor/core';
import type { StyledBlocks } from './block-presentation';
import { usePuck } from '@puckeditor/core';
import type { ReactNode } from 'react';
import {
    copyFields,
    httpsLink,
    linkFields,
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
    Text: Copy;
    Image: Slide;
    ButtonGroup: { items: LinkItem[] };
    SocialLinks: SocialLinksProps;
    ClickToCall: { phone: string | null; label: string };
}>;

export type ExtraBlocks = Omit<ColumnWidgets, 'Text'> & {
    Services: Copy & { items: (Offer & Picture)[] };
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
const offerFields = {
    title: text('Name'),
    body: textarea('Description'),
    price: text('Price'),
    url: text('HTTPS link or page path'),
    linkLabel: text('Link label'),
};
const emptyOffer = {
    title: '',
    body: null,
    price: null,
    url: null,
    linkLabel: null,
};
const widgetLabels = {
    Text: 'Text',
    Image: 'Image',
    ButtonGroup: 'Button group',
    SocialLinks: 'Social links',
    ClickToCall: 'Click to call',
};

function Section({ heading, body, children }: Copy & { children: ReactNode }) {
    return (
        <section className="site-section">
            <div className="site-section-inner">
                <h2>{heading}</h2>
                {body && <p>{body}</p>}
                {children}
            </div>
        </section>
    );
}

function FeedLink({
    label,
    href,
    editing,
    button,
}: {
    label: string;
    href?: string;
    editing: boolean;
    button?: boolean;
}) {
    if (editing) {
        return (
            <span className={button ? 'site-button' : undefined}>{label}</span>
        );
    }

    return href ? (
        <a className={button ? 'site-button' : undefined} href={href}>
            {label}
        </a>
    ) : null;
}

function OfferGrid({
    items,
    design,
    editing,
}: {
    items: (Offer & Partial<Picture>)[];
    design?: RenderDesign;
    editing: boolean;
}) {
    return (
        <div className="site-block-grid">
            {items.map((item, index) => (
                <article className="site-block-card" key={index}>
                    <SitePicture
                        assetId={item.assetId ?? null}
                        alt={item.alt ?? null}
                        design={design}
                    />
                    <h3>{item.title}</h3>
                    {item.price && <strong>{item.price}</strong>}
                    {item.body && <p>{item.body}</p>}
                    {item.url && (
                        <div className="site-content-action">
                            <FeedLink
                                label={item.linkLabel || 'Learn more'}
                                href={pageLink(item.url, design)}
                                editing={editing}
                                button
                            />
                        </div>
                    )}
                </article>
            ))}
        </div>
    );
}

function ColumnInsert({ id, slot }: { id: string; slot: 'left' | 'right' }) {
    const { dispatch, getItemById } = usePuck();
    const content: unknown = getItemById(id)?.props[slot];
    const length = Array.isArray(content) ? content.length : 0;
    return (
        <select
            aria-label={`Add widget to ${slot} column`}
            className="site-column-insert"
            value=""
            disabled={length >= 8}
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
}

export function extraBlocks(
    design?: RenderDesign,
): Config<ExtraBlocks>['components'] {
    const picture = pictureFields(design);
    const caption = { ...picture, caption: text('Caption') };
    const links = {
        type: 'array',
        label: 'Links',
        arrayFields: linkFields,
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
        render: ({ heading, body, url, puck }) => (
            <Section heading={heading} body={body}>
                <ProviderEmbed
                    type={type}
                    title={heading}
                    url={url}
                    editing={puck.isEditing}
                />
            </Section>
        ),
    });

    return {
        Services: {
            label: 'Services grid',
            fields: {
                ...copyFields,
                items: {
                    type: 'array',
                    label: 'Services',
                    arrayFields: { ...offerFields, ...picture },
                    defaultItemProps: {
                        ...emptyOffer,
                        title: 'Service name',
                        ...emptyPicture,
                    },
                    max: 12,
                    getItemSummary: (item) => item.title,
                },
            },
            defaultProps: { heading: 'Our services', body: null, items: [] },
            render: ({ heading, body, items, puck }) => (
                <Section heading={heading} body={body}>
                    <OfferGrid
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
            render: ({ heading, body, items, puck }) => (
                <Section heading={heading} body={body}>
                    <div className="site-block-grid site-gallery">
                        {items.map(
                            (item, index) =>
                                (item.assetId || puck.isEditing) && (
                                    <figure key={index}>
                                        {item.assetId ? (
                                            <SitePicture
                                                {...item}
                                                design={design}
                                            />
                                        ) : (
                                            <div className="site-image-placeholder">
                                                Choose an image
                                            </div>
                                        )}
                                        {item.caption && (
                                            <figcaption>
                                                {item.caption}
                                            </figcaption>
                                        )}
                                    </figure>
                                ),
                        )}
                    </div>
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
                heading: 'What customers say',
                body: null,
                items: [],
            },
            render: ({ heading, body, items }) => (
                <Section heading={heading} body={body}>
                    <div className="site-block-grid">
                        {items.map((item, index) => (
                            <figure className="site-block-card" key={index}>
                                <blockquote>{item.quote}</blockquote>
                                <figcaption>
                                    <strong>{item.name}</strong>
                                    {item.detail && (
                                        <span> · {item.detail}</span>
                                    )}
                                </figcaption>
                            </figure>
                        ))}
                    </div>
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
            render: ({ heading, body, items }) => (
                <Section heading={heading} body={body}>
                    <div className="site-faq">
                        {items.map((item, index) => (
                            <details key={index}>
                                <summary>{item.question}</summary>
                                <p>{item.answer}</p>
                            </details>
                        ))}
                    </div>
                </Section>
            ),
        },
        BusinessInfo: {
            label: 'Business info',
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
                heading,
                body,
                address,
                hours,
                phone,
                directions,
                puck,
            }) => (
                <Section heading={heading} body={body}>
                    <div className="site-block-grid">
                        {(address || directions) && (
                            <div className="site-block-card">
                                <h3>Location</h3>
                                {address && <address>{address}</address>}
                                {directions && (
                                    <FeedLink
                                        label="Get directions"
                                        href={httpsLink(directions)}
                                        editing={puck.isEditing}
                                    />
                                )}
                            </div>
                        )}
                        {hours && (
                            <div className="site-block-card">
                                <h3>Opening hours</h3>
                                <p>{hours}</p>
                            </div>
                        )}
                        {phone && (
                            <div className="site-block-card">
                                <h3>Phone</h3>
                                <FeedLink
                                    label={phone}
                                    href={phoneLink(phone)}
                                    editing={puck.isEditing}
                                />
                            </div>
                        )}
                    </div>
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
                    arrayFields: offerFields,
                    defaultItemProps: { ...emptyOffer, title: 'Plan name' },
                    max: 8,
                    getItemSummary: (item) => item.title,
                },
            },
            defaultProps: { heading: 'Pricing', body: null, items: [] },
            render: ({ heading, body, items, puck }) => (
                <Section heading={heading} body={body}>
                    <OfferGrid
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
            render: ({ heading, body, items }) => (
                <Section heading={heading} body={body}>
                    <div className="site-block-grid">
                        {items.map((item, index) => (
                            <article className="site-block-card" key={index}>
                                <SitePicture {...item} design={design} />
                                <h3>{item.name}</h3>
                                {item.role && <strong>{item.role}</strong>}
                                {item.body && <p>{item.body}</p>}
                            </article>
                        ))}
                    </div>
                </Section>
            ),
        },
        Image: {
            label: 'Image',
            fields: caption,
            defaultProps: { ...emptyPicture, caption: null },
            render: ({ assetId, alt, caption, puck }) => (
                <figure className="site-widget site-widget-image">
                    {assetId ? (
                        <SitePicture
                            assetId={assetId}
                            alt={alt}
                            design={design}
                        />
                    ) : (
                        puck.isEditing && (
                            <div className="site-image-placeholder">
                                Choose an image from the media library
                            </div>
                        )
                    )}
                    {caption && <figcaption>{caption}</figcaption>}
                </figure>
            ),
        },
        ButtonGroup: {
            label: 'Button group',
            fields: { items: links },
            defaultProps: { items: [] },
            render: ({ items, puck }) => (
                <div className="site-widget site-widget-links">
                    {items.map((item, index) => (
                        <FeedLink
                            key={index}
                            label={item.label}
                            href={pageLink(item.url, design)}
                            editing={puck.isEditing}
                            button
                        />
                    ))}
                    {puck.isEditing && !items.length && (
                        <span>Add a button in the block settings.</span>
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
                        ...linkFields,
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
            render: ({ puck, ...props }) => (
                <SocialLinks
                    {...props}
                    design={design}
                    editing={puck.isEditing}
                />
            ),
        },
        ClickToCall: {
            label: 'Click to call',
            fields: { phone: text('Phone'), label: text('Button label') },
            defaultProps: { phone: null, label: 'Call us' },
            render: ({ phone, label, puck }) => (
                <div className="site-widget">
                    <FeedLink
                        label={label}
                        href={phoneLink(phone)}
                        editing={puck.isEditing}
                        button
                    />
                </div>
            ),
        },
        Video: embed('Video', 'Video', 'YouTube or Vimeo link'),
        Booking: embed(
            'Booking',
            'Booking calendar',
            'Calendly scheduling link',
        ),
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
            }) => (
                <section className="site-section site-columns">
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
