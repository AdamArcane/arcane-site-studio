import { Form, Head, Link } from '@inertiajs/react';
import { Pagination } from '@/builder/pagination';
import type { Paginated, SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, show as showImage, store, update } from '@/routes/site-media';
import { show as showSite } from '@/routes/sites';

type Props = {
    site: SiteSummary;
    archived: boolean;
    images: Paginated<{ id: string; name: string }>;
};

export default function Media({ site, archived, images }: Props) {
    return (
        <main className="mx-auto w-full max-w-5xl space-y-6 p-5 sm:p-10">
            <Head title={`Media library · ${site.name}`} />
            <header className="space-y-3">
                <Link
                    href={showSite(site.id)}
                    className="text-sm text-muted-foreground underline"
                >
                    {site.name}
                </Link>
                <h1 className="font-serif text-4xl tracking-tight">
                    Media library
                </h1>
            </header>
            {!archived && (
                <Form
                    {...store.form(site.id)}
                    resetOnSuccess
                    className="space-y-3 rounded-xl border bg-card p-5"
                >
                    {({ errors, processing }) => (
                        <>
                            <Label htmlFor="image">Choose an image</Label>
                            <p
                                id="upload-help"
                                className="text-sm text-muted-foreground"
                            >
                                JPEG, PNG, or WebP, up to 5 MB. Uploaded images
                                are available in Image and text sections on this
                                website.
                            </p>
                            <Input
                                id="image"
                                name="image"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                aria-describedby="upload-help"
                                className="max-w-sm"
                                required
                            />
                            <InputError message={errors.image} />
                            <Button disabled={processing}>Upload image</Button>
                        </>
                    )}
                </Form>
            )}
            <nav aria-label="Media filters" className="flex gap-2">
                <Button asChild variant={archived ? 'ghost' : 'outline'}>
                    <Link
                        href={index(site.id)}
                        aria-current={archived ? undefined : 'page'}
                    >
                        Images
                    </Link>
                </Button>
                <Button asChild variant={archived ? 'outline' : 'ghost'}>
                    <Link
                        href={index(site.id, { query: { archived: 1 } })}
                        aria-current={archived ? 'page' : undefined}
                    >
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
                                    className="aspect-[4/3] w-full bg-muted object-contain"
                                    loading="lazy"
                                />
                                <div className="flex flex-wrap items-center justify-between gap-3 p-4">
                                    <p className="min-w-0 text-sm font-medium wrap-anywhere">
                                        {image.name}
                                    </p>
                                    <Form {...update.form(params)}>
                                        {({ processing }) => (
                                            <>
                                                <input
                                                    type="hidden"
                                                    name="archived"
                                                    value={archived ? '0' : '1'}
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
                                </div>
                            </li>
                        );
                    })}
                </ul>
            ) : (
                <p className="text-sm text-muted-foreground">
                    {archived
                        ? 'No archived images.'
                        : 'No images uploaded yet.'}
                </p>
            )}
            {!archived && images.data.length > 0 && (
                <p className="text-sm text-muted-foreground">
                    Archived images remain visible in sections that already use
                    them.
                </p>
            )}
            <Pagination {...images} />
        </main>
    );
}
