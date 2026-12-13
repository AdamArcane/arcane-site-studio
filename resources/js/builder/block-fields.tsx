import type { CustomField } from '@puckeditor/core';
import type { ReactNode } from 'react';
import type { RenderDesign } from './theme';

export type Copy = { heading: string; body: string | null };
export type Picture = { assetId: string | null; alt: string | null };
export type LinkItem = { label: string; url: string };

export const copyFields = {
    heading: { type: 'text', label: 'Heading' },
    body: { type: 'textarea', label: 'Body' },
} as const;

export const linkFields = {
    label: { type: 'text', label: 'Label' },
    url: { type: 'text', label: 'HTTPS link or page path' },
} as const;

export function imageOptions(
    design: RenderDesign | undefined,
    selected: string | null,
) {
    return (
        design?.images.filter(
            (image) => !image.archived || image.id === selected,
        ) ?? []
    );
}

export function pictureFields(design?: RenderDesign) {
    const assetId: CustomField<string | null> = {
        type: 'custom',
        label: 'Library image',
        render: ({ id, value, onChange, readOnly }) => (
            <select
                id={id}
                aria-label="Library image"
                className="w-full min-w-0 rounded-md border bg-background p-2 text-sm"
                value={value ?? ''}
                disabled={readOnly}
                onChange={(event) => onChange(event.target.value || null)}
            >
                <option value="">No image</option>
                {imageOptions(design, value).map((image) => (
                    <option key={image.id} value={image.id}>
                        {image.name}
                        {image.archived ? ' (archived)' : ''}
                    </option>
                ))}
            </select>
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
    fallback = null,
}: Picture & { design?: RenderDesign; fallback?: ReactNode }) {
    const image = design?.images.find((item) => item.id === assetId);
    return image ? (
        <img src={image.url} alt={alt ?? ''} loading="lazy" decoding="async" />
    ) : (
        fallback
    );
}
