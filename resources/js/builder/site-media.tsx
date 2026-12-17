import { createContext, use, useState } from 'react';
import type { ReactNode } from 'react';
import type { RenderDesign, SiteDesign, SiteImage } from './theme';

const SiteMediaContext = createContext<{
    images: SiteImage[];
    siteId: number;
    stockImages: boolean;
    addImage: (image: SiteImage) => void;
} | null>(null);

export function SiteMediaProvider({
    design,
    children,
}: {
    design: SiteDesign;
    children: ReactNode;
}) {
    const [uploads, setUploads] = useState<SiteImage[]>([]);
    const images = [
        ...uploads.filter(
            (upload) => !design.images.some((image) => image.id === upload.id),
        ),
        ...design.images,
    ];

    return (
        <SiteMediaContext.Provider
            value={{
                images,
                siteId: design.siteId,
                stockImages: design.stockImages ?? false,
                addImage: (image) =>
                    setUploads((current) => [
                        image,
                        ...current.filter(({ id }) => id !== image.id),
                    ]),
            }}
        >
            {children}
        </SiteMediaContext.Provider>
    );
}

export function useSiteMedia() {
    return use(SiteMediaContext);
}

export function useSiteImage(id: string | null, design?: RenderDesign) {
    return (useSiteMedia()?.images ?? design?.images)?.find(
        (image) => image.id === id,
    );
}
