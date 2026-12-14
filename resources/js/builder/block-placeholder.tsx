import { registerOverlayPortal } from '@puckeditor/core';
import {
    CalendarDays,
    CircleHelp,
    Columns2,
    CreditCard,
    Image,
    Images,
    MapPin,
    MessageSquare,
    MousePointer2,
    Phone,
    Play,
    Quote,
    Text,
    Users,
    Wrench,
} from 'lucide-react';
import { createContext, useContext, useId } from 'react';
import type { ReactNode } from 'react';

export const OpenBlockInspector = createContext<
    ((contentBlockId?: string, itemIndex?: number) => void) | null
>(null);

const placeholders = {
    Hero: [
        Text,
        'Introduce your business',
        'Write a short introduction for visitors.',
    ],
    Text: [Text, 'Add text', 'Tell visitors more about this topic.'],
    ContactForm: [
        MessageSquare,
        'Introduce the form',
        'Tell visitors what they can contact you about.',
    ],
    CallToAction: [
        MousePointer2,
        'Describe the next step',
        'Tell visitors what to expect when they use the button.',
    ],
    Services: [
        Wrench,
        'Add a service',
        'Give each service a name and a short description.',
    ],
    Gallery: [
        Images,
        'Add gallery images',
        'Add images from your media library.',
    ],
    Image: [
        Image,
        'Choose an image',
        'Select an image from your media library.',
    ],
    Testimonials: [
        Quote,
        'Add a testimonial',
        'Add a customer quote and who said it.',
    ],
    Faq: [
        CircleHelp,
        'Add a question',
        'Start with a question customers often ask.',
    ],
    BusinessInfo: [
        MapPin,
        'Add business details',
        'Enter an address, opening hours, or a phone number.',
    ],
    Pricing: [
        CreditCard,
        'Add a plan',
        'Add a plan name, price, and what it includes.',
    ],
    Team: [Users, 'Add a team member', 'Add their name, role, and photo.'],
    ButtonGroup: [
        MousePointer2,
        'Add a button',
        'Give each button a label and a link.',
    ],
    ClickToCall: [
        Phone,
        'Set a phone number',
        'Enter the number visitors should call.',
    ],
    Video: [Play, 'Add a video', 'Paste a YouTube or Vimeo link.'],
    Booking: [
        CalendarDays,
        'Add a booking calendar',
        'Paste a Calendly scheduling link.',
    ],
    Map: [MapPin, 'Add a map', 'Paste the embed URL from Google Maps.'],
    left: [Columns2, 'Left column', 'Choose a widget or drag one here.'],
    right: [Columns2, 'Right column', 'Choose a widget or drag one here.'],
} as const;

export function BlockPlaceholder({
    kind,
    blockId,
    image = false,
    children,
}: {
    kind: keyof typeof placeholders;
    blockId?: string;
    image?: boolean;
    children?: ReactNode;
}) {
    const openInspector = useContext(OpenBlockInspector);
    const titleId = useId();
    const [Icon, title, hint] = placeholders[kind];
    const Container = image ? 'span' : 'div';

    return (
        <Container
            className={
                image
                    ? 'site-block-placeholder site-image-placeholder'
                    : 'site-block-placeholder'
            }
        >
            <Icon size={21} aria-hidden="true" />
            <Container className="site-block-placeholder-copy">
                <strong id={titleId}>{title}</strong>
                <span>{hint}</span>
                {children}
                {blockId && openInspector && (
                    <button
                        type="button"
                        className="site-block-placeholder-action"
                        ref={(element) =>
                            registerOverlayPortal(element, {
                                disableDrag: true,
                            })
                        }
                        aria-describedby={titleId}
                        onClick={(event) => {
                            event.stopPropagation();
                            openInspector(blockId);
                        }}
                    >
                        Edit content
                    </button>
                )}
            </Container>
        </Container>
    );
}
