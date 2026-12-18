import { Form, Head, Link } from '@inertiajs/react';
import {
    Archive,
    ImagePlus,
    Images,
    Plus,
    Sparkles,
    Trash2,
    Upload,
} from 'lucide-react';
import { Pagination } from '@/builder/pagination';
import type { Paginated, SiteSummary } from '@/builder/types';
import { confirmVisit } from '@/components/confirm-visit';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { siteToolLayout } from '@/layouts/app/site-tool-layout';
import {
    show as showSample,
    store as storeSample,
} from '@/routes/sample-images';
import {
    destroy,
    index,
    show as showImage,
    store,
    update,
} from '@/routes/site-media';

import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';

type Props = {
    site: SiteSummary;
    archived: boolean;
    storage: { used: number; limit: number | null };
    images: Paginated<{ id: string; name: string }>;
    samples: { id: string; label: string }[];
};

function formatBytes(bytes: number): string {
    if (bytes >= 1024 ** 3) {
        return `${(bytes / 1024 ** 3).toFixed(1)} GB`;
    }

    return `${Math.round(bytes / 1024 ** 2)} MB`;
}

export default function Media({
    site,
    archived,
    storage,
    images,
    samples,
}: Props) {
    const percent = storage.limit
        ? Math.min(100, Math.round((storage.used / storage.limit) * 100))
        : 0;

    return (
        <WorkspacePage>
            <Head title={`Media library · ${site.name}`} />
            <WorkspaceHeader title="Media library" />
            {!archived && (
                <Form
                    {...store.form(site.id)}
                    resetOnSuccess
                    className="rounded-xl border bg-card p-4 sm:p-6"
                >
                    {({ errors, processing, progress }) => (
                        <div className="flex flex-wrap items-start gap-4">
                            <span
                                className="workspace-icon grid size-11 shrink-0 place-items-center rounded-lg"
                                aria-hidden="true"
                            >
                                <ImagePlus size={21} />
                            </span>
                            <div className="min-w-0 flex-1 space-y-3">
                                <Label
                                    htmlFor="image"
                                    className="font-serif text-2xl leading-tight tracking-tight"
                                >
                                    Choose an image
                                </Label>
                                <p
                                    id="upload-help"
                                    className="text-sm text-muted-foreground"
                                >
                                    JPEG, PNG, or WebP, up to 5 MB. Reuse
                                    uploaded images in your pages or as your
                                    website logo.
                                </p>
                                {storage.limit !== null && (
                                    <div className="max-w-sm space-y-1.5">
                                        <div
                                            role="progressbar"
                                            aria-label="Image storage used"
                                            aria-valuemin={0}
                                            aria-valuemax={100}
                                            aria-valuenow={percent}
                                            className="h-1.5 overflow-hidden rounded-full bg-muted"
                                        >
                                            <div
                                                className={`h-full rounded-full ${percent >= 90 ? 'bg-destructive' : 'bg-primary'}`}
                                                style={{ width: `${percent}%` }}
                                            />
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            {formatBytes(storage.used)} of{' '}
                                            {formatBytes(storage.limit)} used
                                        </p>
                                    </div>
                                )}
                                <div className="flex flex-col gap-2 sm:flex-row">
                                    <Input
                                        id="image"
                                        name="image"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        aria-describedby={
                                            errors.image
                                                ? 'upload-help upload-error'
                                                : 'upload-help'
                                        }
                                        aria-invalid={Boolean(errors.image)}
                                        className="h-10 max-w-sm min-w-0 bg-background"
                                        required
                                    />
                                    <Button
                                        className="h-10 w-fit shrink-0"
                                        disabled={processing}
                                    >
                                        <Upload aria-hidden="true" />
                                        {progress
                                            ? `Uploading ${progress.percentage}%`
                                            : 'Upload image'}
                                    </Button>
                                </div>
                                <InputError
                                    id="upload-error"
                                    message={errors.image}
                                />
                            </div>
                        </div>
                    )}
                </Form>
            )}
            {!archived && (
                <section
                    aria-labelledby="samples-heading"
                    className="rounded-xl border bg-card p-4 sm:p-6"
                >
                    <div className="flex items-start gap-4">
                        <span
                            className="workspace-icon grid size-11 shrink-0 place-items-center rounded-lg"
                            aria-hidden="true"
                        >
                            <Sparkles size={21} />
                        </span>
                        <div className="min-w-0 space-y-1">
                            <h2
                                id="samples-heading"
                                className="font-serif text-2xl leading-tight tracking-tight"
                            >
                                Sample images
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Abstract artwork drawn in your theme's brand
                                color, free to use until you have your own
                                photos. Adding one puts a copy in your library.
                            </p>
                        </div>
                    </div>
                    <ul className="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                        {samples.map((sample) => (
                            <li
                                key={sample.id}
                                className="overflow-hidden rounded-lg border bg-background"
                            >
                                <img
                                    src={showSample.url({
                                        site: site.id,
                                        style: sample.id,
                                    })}
                                    alt=""
                                    width={480}
                                    height={300}
                                    loading="lazy"
                                    className="aspect-[8/5] w-full object-cover"
                                />
                                <Form
                                    {...storeSample.form(site.id)}
                                    options={{ preserveScroll: true }}
                                >
                                    {({ processing }) => (
                                        <>
                                            <input
                                                type="hidden"
                                                name="style"
                                                value={sample.id}
                                            />
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                className="w-full justify-between rounded-none"
                                                disabled={processing}
                                                aria-label={`Add ${sample.label} to the media library`}
                                            >
                                                {sample.label}
                                                <Plus aria-hidden="true" />
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            <nav
                aria-label="Media filters"
                className="inline-flex gap-1 rounded-lg border bg-card p-1"
            >
                <Button asChild variant={archived ? 'ghost' : 'default'}>
                    <Link
                        href={index(site.id)}
                        aria-current={archived ? undefined : 'page'}
                    >
                        <Images aria-hidden="true" />
                        Images
                    </Link>
                </Button>
                <Button asChild variant={archived ? 'default' : 'ghost'}>
                    <Link
                        href={index(site.id, { query: { archived: 1 } })}
                        aria-current={archived ? 'page' : undefined}
                    >
                        <Archive aria-hidden="true" />
                        Archived
                    </Link>
                </Button>
            </nav>
            {images.data.length > 0 ? (
                <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {images.data.map((image) => {
                        const params = { site: site.id, image: image.id };

                        return (
                            <li
                                key={image.id}
                                className="overflow-hidden rounded-xl border bg-card"
                            >
                                <img
                                    src={showImage.url(params)}
                                    alt=""
                                    className="workspace-icon aspect-[4/3] w-full border-b object-contain p-2"
                                    loading="lazy"
                                />
                                <div className="flex flex-wrap items-center justify-between gap-3 p-4">
                                    <p className="min-w-0 text-sm font-medium wrap-anywhere">
                                        {image.name}
                                    </p>
                                    <div className="flex gap-2">
                                        <Form {...update.form(params)}>
                                            {({ processing }) => (
                                                <>
                                                    <input
                                                        type="hidden"
                                                        name="archived"
                                                        value={
                                                            archived ? '0' : '1'
                                                        }
                                                    />
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={processing}
                                                        aria-label={`${archived ? 'Restore' : 'Archive'} ${image.name}`}
                                                    >
                                                        {archived
                                                            ? 'Restore'
                                                            : 'Archive'}
                                                    </Button>
                                                </>
                                            )}
                                        </Form>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="text-destructive hover:text-destructive"
                                            aria-label={`Delete ${image.name}`}
                                            onClick={() =>
                                                confirmVisit(
                                                    `Permanently delete ${image.name}? This cannot be undone.`,
                                                    destroy(params),
                                                )
                                            }
                                        >
                                            <Trash2 aria-hidden="true" />
                                            Delete
                                        </Button>
                                    </div>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            ) : (
                <div className="grid justify-items-center gap-3 rounded-xl border border-dashed bg-card p-7 text-center sm:p-10">
                    <span
                        className="workspace-icon grid size-11 place-items-center rounded-lg"
                        aria-hidden="true"
                    >
                        {archived ? (
                            <Archive size={21} />
                        ) : (
                            <Images size={21} />
                        )}
                    </span>
                    <p className="text-sm text-muted-foreground">
                        {archived
                            ? 'No archived images.'
                            : 'No images uploaded yet.'}
                    </p>
                </div>
            )}
            {!archived && images.data.length > 0 && (
                <p className="text-sm text-muted-foreground">
                    Archived images remain visible in sections that already use
                    them.
                </p>
            )}
            <Pagination {...images} />
        </WorkspacePage>
    );
}

Media.layout = siteToolLayout;
