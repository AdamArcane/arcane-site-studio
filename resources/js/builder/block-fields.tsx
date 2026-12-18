import type { CustomField } from '@puckeditor/core';
import { useContext } from 'react';
import { AssetPicker } from '@/components/asset-picker';
import { BlockPlaceholder } from './block-placeholder';
import { CanvasButton, CanvasEditing } from './canvas-content';
import type { CanvasImageTarget } from './canvas-content';
import { linkField } from './link-field';
import { useSiteImage } from './site-media';
import type { RenderDesign } from './theme';

export type Copy = { heading: string; body: string | null };
export type Picture = { assetId: string | null; alt: string | null };
export type LinkItem = { label: string; url: string };

export const copyFields = {
    heading: { type: 'text', label: 'Heading' },
    body: { type: 'textarea', label: 'Body' },
} as const;

export function linkFieldSet(design?: RenderDesign) {
    return {
        label: { type: 'text', label: 'Label' },
        url: linkField('HTTPS link or page path', design, ''),
    } as const;
}

export function pictureFields() {
    const assetId: CustomField<string | null> = {
        type: 'custom',
        label: 'Library image',
        render: ({ id, value, onChange, readOnly }) => (
            <AssetPicker
                id={id}
                label="Library image"
                value={value}
                onChange={onChange}
                disabled={readOnly}
            />
        ),
    };

    return {
        assetId,
        alt: { type: 'text', label: 'Image description (blank if decorative)' },
    } as const;
}

export function httpsLink(url: string | null): string | undefined {
    if (!url) {
        return undefined;
    }

    try {
        const parsed = new URL(url);
        return parsed.protocol === 'https:' ? parsed.href : undefined;
    } catch {
        return undefined;
    }
}

export function pageLink(url: string | null, design?: RenderDesign) {
    const internal = url?.match(
        /^(\/(?:[a-z0-9]+(?:-[a-z0-9]+)*)?)?(#section-[a-z0-9]+(?:-[a-z0-9]+)*)?$/,
    );
    if (internal) {
        const [, path, anchor] = internal;
        if (path) {
            const destination = design?.pageLinks
                ? design.pageLinks[path]
                : path;
            return destination ? destination + (anchor ?? '') : undefined;
        }
        return anchor;
    }

    return httpsLink(url);
}

export function phoneLink(phone: string | null) {
    return phone && /^\+?[0-9][0-9 ().-]{2,29}$/.test(phone)
        ? `tel:${phone.replace(/[^+0-9]/g, '')}`
        : undefined;
}

export function SitePicture({
    assetId,
    alt,
    design,
    editTarget,
    eager = false,
}: Picture & {
    design?: RenderDesign;
    editTarget?: Pick<CanvasImageTarget, 'blockId' | 'path'>;
    /** Above-the-fold images load immediately. */
    eager?: boolean;
}) {
    const image = useSiteImage(assetId, design);
    const editing = useContext(CanvasEditing);
    const picture = image && (
        <img
            src={image.url}
            data-part="image"
            alt={alt ?? ''}
            loading={eager ? 'eager' : 'lazy'}
            decoding="async"
        />
    );

    if (editTarget && editing) {
        const label = assetId ? 'Change image' : 'Choose an image';
        return (
            <CanvasButton
                className="editor-canvas-image"
                aria-label={alt ? `${label}: ${alt}` : label}
                title={label}
                onClick={(event) =>
                    editing.openImage({
                        ...editTarget,
                        value: assetId,
                        trigger: event.currentTarget,
                    })
                }
            >
                {picture ?? <BlockPlaceholder kind="Image" image />}
            </CanvasButton>
        );
    }

    return (
        picture ??
        (editTarget && (
            <BlockPlaceholder kind="Image" blockId={editTarget.blockId} image />
        ))
    );
}
