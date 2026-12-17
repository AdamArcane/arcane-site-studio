import { useState } from 'react';
import { CanvasAction } from './canvas-content';
import { BlockPlaceholder } from './block-placeholder';

export type EmbedType = 'Video' | 'Booking' | 'Map';

const label = { Video: 'video', Booking: 'Calendly', Map: 'map' };

function embedSource(
    type: EmbedType,
    value: string | null,
): string | undefined {
    if (!value) {
        return undefined;
    }

    if (type === 'Map') {
        return /^https:\/\/www\.google\.com\/maps\/embed\?pb=[A-Za-z0-9%!.~_()*+,;=:@/?-]+$/.test(
            value,
        )
            ? value
            : undefined;
    }

    if (type === 'Booking') {
        return /^https:\/\/calendly\.com\/[A-Za-z0-9_-]+(?:\/[A-Za-z0-9_-]+)?\/?$/.test(
            value,
        )
            ? value
            : undefined;
    }

    const youtube = value.match(
        /^https:\/\/(?:(?:www\.)?youtube\.com\/(?:watch\?v=|(?:embed|shorts)\/)|youtu\.be\/)([A-Za-z0-9_-]{11})(?:[?&#][^\s]*)?$/,
    );
    if (youtube) {
        return `https://www.youtube-nocookie.com/embed/${youtube[1]}`;
    }

    const vimeo = value.match(
        /^https:\/\/(?:(?:www\.)?vimeo\.com\/|player\.vimeo\.com\/video\/)([0-9]+)\/?$/,
    );
    return vimeo ? `https://player.vimeo.com/video/${vimeo[1]}` : undefined;
}

export function ProviderEmbed({
    type,
    blockId,
    url,
    title,
    editing,
}: {
    type: EmbedType;
    blockId: string;
    url: string | null;
    title: string;
    editing: boolean;
}) {
    const [consentedSource, setConsentedSource] = useState<string>();
    const source = embedSource(type, url);
    if (!source) {
        return editing ? (
            <BlockPlaceholder kind={type} blockId={blockId} />
        ) : null;
    }

    const linkLabel =
        type === 'Booking'
            ? 'Open Calendly'
            : `Open ${label[type]} on its provider`;

    if (editing) {
        return (
            <div
                className={`site-provider site-provider-${type.toLowerCase()}`}
            >
                <CanvasAction
                    blockId={blockId}
                    className="site-button"
                    editLabel={`Edit ${label[type]} URL`}
                >
                    Load {label[type]}
                </CanvasAction>
                <CanvasAction
                    blockId={blockId}
                    className="site-provider-link"
                    editLabel={`Edit provider link for ${label[type]}`}
                >
                    {linkLabel}
                </CanvasAction>
            </div>
        );
    }

    return (
        <div className={`site-provider site-provider-${type.toLowerCase()}`}>
            {source === consentedSource ? (
                <iframe
                    src={source}
                    title={title}
                    loading="lazy"
                    referrerPolicy="strict-origin-when-cross-origin"
                    sandbox="allow-scripts allow-same-origin allow-forms allow-popups"
                    allowFullScreen
                />
            ) : (
                <button
                    className="site-button"
                    data-part="button"
                    type="button"
                    onClick={() => setConsentedSource(source)}
                >
                    Load {label[type]}
                </button>
            )}
            {url && (
                <a
                    className="site-provider-link"
                    href={url}
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    {linkLabel}
                </a>
            )}
        </div>
    );
}
