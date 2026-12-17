import {
    Check,
    ImageIcon,
    Images,
    LoaderCircle,
    Search,
    Upload,
    X,
} from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { sampleImages } from '@/builder/sample-images';
import { useSiteMedia } from '@/builder/site-media';
import type { SiteImage } from '@/builder/theme';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
    index as searchStock,
    store as storeStock,
} from '@/routes/stock-images';
import {
    show as showSample,
    store as storeSample,
} from '@/routes/sample-images';
import { store } from '@/routes/site-media';

type StockPhoto = {
    id: number;
    alt: string;
    photographer: string;
    thumbnail: string;
};

function csrfHeader() {
    const cookie = document.cookie
        .split('; ')
        .find((entry) => entry.startsWith('XSRF-TOKEN='));

    return decodeURIComponent(cookie?.slice('XSRF-TOKEN='.length) ?? '');
}

export function AssetPicker({
    id,
    label,
    value,
    onChange,
    disabled,
    canvasDialog,
}: {
    id?: string;
    label: string;
    value: string | null;
    onChange: (id: string | null) => void;
    disabled?: boolean;
    canvasDialog?: { onClose: () => void; trigger: HTMLElement };
}) {
    const media = useSiteMedia();
    const [open, setOpen] = useState(false);
    const [pending, setPending] = useState<string | null>(value);
    const [query, setQuery] = useState('');
    const [uploading, setUploading] = useState(false);
    const [error, setError] = useState('');
    const [tab, setTab] = useState<'library' | 'stock'>('library');
    const [stockQuery, setStockQuery] = useState('');
    const [stock, setStock] = useState<StockPhoto[] | null>(null);
    const [stockPage, setStockPage] = useState(1);
    const [stockMore, setStockMore] = useState(false);
    const [searching, setSearching] = useState(false);
    const fileInput = useRef<HTMLInputElement>(null);
    const trigger = useRef<HTMLButtonElement>(null);
    const radioGroup = useId();

    const images = media?.images ?? [];
    const selected = images.find((image) => image.id === value);
    const selectedName = selected
        ? `${selected.name ?? label}${selected.archived ? ' (archived)' : ''}`
        : null;
    const available = images.filter((image) => !image.archived);
    const matches = available.filter((image) =>
        image.name?.toLowerCase().includes(query.trim().toLowerCase()),
    );
    const candidate = matches.find((image) => image.id === pending);

    async function upload(file: File) {
        if (!media || uploading) {
            return;
        }

        setError('');
        if (file.size > 5 * 1024 * 1024) {
            setError('Choose an image up to 5 MB.');
            return;
        }

        setUploading(true);
        try {
            const cookie = document.cookie
                .split('; ')
                .find((entry) => entry.startsWith('XSRF-TOKEN='));
            const body = new FormData();
            body.append('image', file);
            const response = await fetch(store.url(media.siteId), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(
                        cookie?.slice('XSRF-TOKEN='.length) ?? '',
                    ),
                },
                body,
            });

            if (response.status === 422) {
                const result = await response.json();
                setError(result.errors?.image?.[0] ?? 'Choose a valid image.');
                return;
            }

            if (!response.ok) {
                throw new Error('Upload failed.');
            }

            const image: SiteImage = await response.json();
            media.addImage(image);
            setQuery('');
            setPending(image.id);
        } catch {
            setError('The upload could not be completed. Please try again.');
        } finally {
            setUploading(false);
        }
    }

    async function addSample(style: string) {
        if (!media || uploading) {
            return;
        }

        setError('');
        setUploading(true);
        try {
            const cookie = document.cookie
                .split('; ')
                .find((entry) => entry.startsWith('XSRF-TOKEN='));
            const response = await fetch(storeSample.url(media.siteId), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(
                        cookie?.slice('XSRF-TOKEN='.length) ?? '',
                    ),
                },
                body: JSON.stringify({ style }),
            });

            if (!response.ok) {
                throw new Error('Sample failed.');
            }

            const image: SiteImage = await response.json();
            media.addImage(image);
            setQuery('');
            setPending(image.id);
        } catch {
            setError('The sample image could not be added. Please try again.');
        } finally {
            setUploading(false);
        }
    }

    async function searchStockPhotos(page = 1) {
        const term = stockQuery.trim();
        if (!media || !term || searching) {
            return;
        }

        setError('');
        setSearching(true);
        try {
            const response = await fetch(
                searchStock.url(media.siteId, {
                    query: { q: term, page },
                }),
                { headers: { Accept: 'application/json' } },
            );

            if (!response.ok) {
                throw new Error('Search failed.');
            }

            const result: { photos: StockPhoto[]; hasMore: boolean } =
                await response.json();
            setStock((current) =>
                page > 1
                    ? [...(current ?? []), ...result.photos]
                    : result.photos,
            );
            setStockPage(page);
            setStockMore(result.hasMore);
        } catch {
            setError('Stock photos could not be searched. Please try again.');
        } finally {
            setSearching(false);
        }
    }

    async function addStock(photo: StockPhoto) {
        if (!media || uploading) {
            return;
        }

        setError('');
        setUploading(true);
        try {
            const response = await fetch(storeStock.url(media.siteId), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': csrfHeader(),
                },
                body: JSON.stringify({ photo: photo.id }),
            });

            if (response.status === 422) {
                const result = await response.json();
                setError(
                    result.errors?.photo?.[0] ??
                        'That photo could not be added.',
                );
                return;
            }

            if (!response.ok) {
                throw new Error('Stock failed.');
            }

            const image: SiteImage = await response.json();
            media.addImage(image);
            setQuery('');
            setPending(image.id);
            setTab('library');
        } catch {
            setError('The photo could not be added. Please try again.');
        } finally {
            setUploading(false);
        }
    }

    function changeOpen(next: boolean) {
        if (canvasDialog) {
            if (!next) {
                canvasDialog.onClose();
            }
            return;
        }
        if (next) {
            setPending(value);
            setQuery('');
            setError('');
            setStock(null);
            setStockQuery('');
            setTab('library');
        }
        setOpen(next);
    }

    return (
        <Dialog open={Boolean(canvasDialog) || open} onOpenChange={changeOpen}>
            {!canvasDialog && (
                <div className="flex min-w-0 items-center gap-2">
                    <DialogTrigger asChild>
                        <Button
                            ref={trigger}
                            id={id}
                            type="button"
                            variant="outline"
                            className="h-auto min-h-11 min-w-0 flex-1 justify-start px-2 py-1.5"
                            aria-label={
                                value
                                    ? `Change ${label.toLowerCase()}, ${selectedName ?? 'image unavailable'}`
                                    : `Choose ${label.toLowerCase()}`
                            }
                            disabled={disabled || !media}
                        >
                            {selected ? (
                                <img
                                    src={selected.url}
                                    alt=""
                                    className="size-9 shrink-0 rounded bg-muted object-contain"
                                />
                            ) : (
                                <ImageIcon className="ml-1 text-muted-foreground" />
                            )}
                            <span className="min-w-0 truncate">
                                {selectedName ??
                                    (value
                                        ? 'Image unavailable'
                                        : `Choose ${label.toLowerCase()}`)}
                            </span>
                        </Button>
                    </DialogTrigger>
                    {value && !disabled && (
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            className="size-11 shrink-0"
                            aria-label={`Remove ${label.toLowerCase()}`}
                            onClick={() => {
                                onChange(null);
                                trigger.current?.focus();
                            }}
                        >
                            <X aria-hidden="true" />
                        </Button>
                    )}
                </div>
            )}
            <DialogContent
                onCloseAutoFocus={(event) => {
                    if (canvasDialog?.trigger.isConnected) {
                        event.preventDefault();
                        canvasDialog.trigger.focus();
                    }
                }}
                className="max-h-[calc(100dvh-2rem)] grid-rows-[auto_minmax(0,1fr)_auto] gap-0 overflow-hidden p-0 sm:max-w-3xl"
            >
                <header className="space-y-1.5 border-b px-5 py-4 pr-12">
                    <DialogTitle>Choose {label.toLowerCase()}</DialogTitle>
                    <DialogDescription>
                        Select an image from this website’s media library,
                        upload a new one, or search free stock photos.
                    </DialogDescription>
                </header>
                <div className="min-h-0 overflow-y-auto px-5 py-4">
                    <Tabs
                        value={tab}
                        onValueChange={(next) =>
                            setTab(next === 'stock' ? 'stock' : 'library')
                        }
                    >
                        {media?.stockImages && (
                            <TabsList aria-label="Image source">
                                <TabsTrigger value="library">
                                    <Images aria-hidden="true" />
                                    Media library
                                </TabsTrigger>
                                <TabsTrigger value="stock">
                                    <Search aria-hidden="true" />
                                    Stock photos
                                </TabsTrigger>
                            </TabsList>
                        )}
                        {uploading && (
                            <p
                                role="status"
                                className="mt-2 flex items-center gap-2 text-sm"
                            >
                                <LoaderCircle
                                    className="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                                Adding image…
                            </p>
                        )}
                        <InputError
                            className="mt-2"
                            message={error}
                            role="alert"
                        />

                        <TabsContent value="library">
                            <div className="flex flex-wrap items-center gap-2">
                                <Input
                                    type="search"
                                    aria-label="Search images"
                                    placeholder="Search images"
                                    className="min-w-36 flex-1"
                                    value={query}
                                    onChange={(event) =>
                                        setQuery(event.target.value)
                                    }
                                />
                                <input
                                    ref={fileInput}
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    hidden
                                    onChange={(event) => {
                                        const file = event.target.files?.[0];
                                        event.target.value = '';
                                        if (file) {
                                            void upload(file);
                                        }
                                    }}
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={uploading}
                                    onClick={() => fileInput.current?.click()}
                                >
                                    <Upload aria-hidden="true" />
                                    Upload image
                                </Button>
                            </div>
                            <p className="mt-2 text-xs text-muted-foreground">
                                JPEG, PNG, or WebP, up to 5 MB.
                            </p>
                            <div className="mt-3">
                                <p className="text-xs font-medium text-muted-foreground">
                                    Or start with a sample in your brand color
                                </p>
                                <ul className="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-6">
                                    {sampleImages.map((sample) => (
                                        <li key={sample.id}>
                                            <button
                                                type="button"
                                                disabled={uploading || !media}
                                                onClick={() =>
                                                    void addSample(sample.id)
                                                }
                                                aria-label={`Use the ${sample.label} sample image`}
                                                className="block w-full overflow-hidden rounded-md border transition hover:border-foreground/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:opacity-50"
                                            >
                                                {media && (
                                                    <img
                                                        src={showSample.url({
                                                            site: media.siteId,
                                                            style: sample.id,
                                                        })}
                                                        alt=""
                                                        width={480}
                                                        height={300}
                                                        loading="lazy"
                                                        className="aspect-[8/5] w-full object-cover"
                                                    />
                                                )}
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            </div>

                            <div className="mt-4 grid items-start gap-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,0.65fr)]">
                                {candidate && (
                                    <figure className="min-w-0 overflow-hidden rounded-lg border bg-card sm:sticky sm:top-0 sm:col-start-2">
                                        <img
                                            src={candidate.url}
                                            alt=""
                                            className="h-32 w-full bg-muted object-contain sm:h-52"
                                        />
                                        <figcaption className="px-3 py-2 text-sm [overflow-wrap:anywhere]">
                                            {candidate.name}
                                        </figcaption>
                                    </figure>
                                )}
                                {matches.length > 0 ? (
                                    <fieldset className="grid min-w-0 grid-cols-2 gap-2 sm:col-start-1 sm:row-start-1">
                                        <legend className="sr-only">
                                            Images
                                        </legend>
                                        {matches.map((image) => (
                                            <label
                                                key={image.id}
                                                className="relative min-w-0 cursor-pointer"
                                            >
                                                <input
                                                    type="radio"
                                                    name={radioGroup}
                                                    className="peer sr-only"
                                                    checked={
                                                        pending === image.id
                                                    }
                                                    onChange={() =>
                                                        setPending(image.id)
                                                    }
                                                />
                                                <span className="block overflow-hidden rounded-lg border bg-card peer-checked:border-primary peer-focus-visible:ring-2 peer-focus-visible:ring-ring hover:border-primary/70">
                                                    <img
                                                        src={image.url}
                                                        alt=""
                                                        loading="lazy"
                                                        decoding="async"
                                                        className="aspect-[4/3] w-full bg-muted object-cover"
                                                    />
                                                    <span
                                                        className="block truncate px-2 py-2 text-xs"
                                                        title={image.name}
                                                    >
                                                        {image.name}
                                                    </span>
                                                </span>
                                                {pending === image.id && (
                                                    <span className="absolute top-1.5 right-1.5 rounded-full bg-primary p-1 text-primary-foreground">
                                                        <Check
                                                            className="size-3.5"
                                                            aria-hidden="true"
                                                        />
                                                    </span>
                                                )}
                                            </label>
                                        ))}
                                    </fieldset>
                                ) : (
                                    <div className="col-span-full grid min-h-36 place-content-center justify-items-center gap-2 rounded-lg border border-dashed p-4 text-center text-sm text-muted-foreground">
                                        <Images
                                            className="size-5"
                                            aria-hidden="true"
                                        />
                                        {available.length === 0
                                            ? 'No images yet. Upload an image to get started.'
                                            : 'No images match your search.'}
                                    </div>
                                )}
                            </div>
                        </TabsContent>
                        {media?.stockImages && (
                            <TabsContent value="stock">
                                <div>
                                    <form
                                        role="search"
                                        className="flex items-center gap-2"
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            // The picker can sit inside a page's form, which
                                            // React would otherwise submit too.
                                            event.stopPropagation();
                                            void searchStockPhotos();
                                        }}
                                    >
                                        <Input
                                            type="search"
                                            aria-label="Search stock photos"
                                            placeholder="Search free stock photos"
                                            autoFocus
                                            className="min-w-36 flex-1"
                                            value={stockQuery}
                                            onChange={(event) =>
                                                setStockQuery(
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            disabled={
                                                searching || !stockQuery.trim()
                                            }
                                        >
                                            {searching && stockPage === 1 ? (
                                                <LoaderCircle
                                                    className="animate-spin"
                                                    aria-hidden="true"
                                                />
                                            ) : (
                                                <Search aria-hidden="true" />
                                            )}
                                            Search
                                        </Button>
                                    </form>
                                    {stock !== null &&
                                        (stock.length === 0 ? (
                                            <p
                                                role="status"
                                                className="mt-2 text-sm text-muted-foreground"
                                            >
                                                No photos found. Try a different
                                                word.
                                            </p>
                                        ) : (
                                            <>
                                                <ul className="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-6">
                                                    {stock.map((photo) => (
                                                        <li key={photo.id}>
                                                            <button
                                                                type="button"
                                                                disabled={
                                                                    uploading
                                                                }
                                                                onClick={() =>
                                                                    void addStock(
                                                                        photo,
                                                                    )
                                                                }
                                                                aria-label={`Add photo${photo.alt ? `: ${photo.alt}` : ''} by ${photo.photographer}`}
                                                                className="block w-full overflow-hidden rounded-md border transition hover:border-foreground/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:opacity-50"
                                                            >
                                                                <img
                                                                    src={
                                                                        photo.thumbnail
                                                                    }
                                                                    alt=""
                                                                    loading="lazy"
                                                                    className="aspect-[8/5] w-full bg-muted object-cover"
                                                                />
                                                            </button>
                                                        </li>
                                                    ))}
                                                </ul>
                                                <div className="mt-2 flex items-center justify-between gap-2 text-xs text-muted-foreground">
                                                    <span>
                                                        Photos provided by{' '}
                                                        <a
                                                            href="https://www.pexels.com"
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="underline"
                                                        >
                                                            Pexels
                                                        </a>
                                                        . Choosing one copies it
                                                        to your media library.
                                                    </span>
                                                    {stockMore && (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            disabled={searching}
                                                            onClick={() =>
                                                                void searchStockPhotos(
                                                                    stockPage +
                                                                        1,
                                                                )
                                                            }
                                                        >
                                                            Load more
                                                        </Button>
                                                    )}
                                                </div>
                                            </>
                                        ))}
                                </div>
                            </TabsContent>
                        )}
                    </Tabs>
                </div>
                <footer className="flex justify-end gap-2 border-t px-5 py-3">
                    <DialogClose asChild>
                        <Button type="button" variant="outline">
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        disabled={!candidate || uploading}
                        onClick={() => {
                            if (candidate) {
                                onChange(candidate.id);
                                changeOpen(false);
                            }
                        }}
                    >
                        Use image
                    </Button>
                </footer>
            </DialogContent>
        </Dialog>
    );
}
