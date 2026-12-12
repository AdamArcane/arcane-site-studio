import { Form, Head, Link } from '@inertiajs/react';
import { Pagination } from '@/builder/pagination';
import type { Paginated, SavedPage, SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { preview } from '@/routes/pages';
import { destroy, restore, store } from '@/routes/publications';
import { show } from '@/routes/sites';

type Props = {
    site: SiteSummary & {
        public_subdomain: string | null;
        live_publication_id: number | null;
        publication_version: number;
    };
    pages: (SavedPage & {
        seo_title: string | null;
        seo_description: string | null;
    })[];
    domain: string | null;
    publicUrl: string | null;
    source: string;
    homepage: string | null;
    publications: Paginated<{ id: number; created_at: string }>;
};

export default function Publishing({
    site,
    pages,
    domain,
    publicUrl,
    source,
    homepage,
    publications,
}: Props) {
    const live = site.live_publication_id !== null;
    const defaultHome =
        pages.find((page) => page.slug === homepage) ??
        pages.find((page) => page.slug === 'home') ??
        pages[0];

    return (
        <main className="mx-auto w-full max-w-4xl space-y-8 p-5 sm:p-10">
            <Head title={`Publishing · ${site.name}`} />
            <header className="space-y-3">
                <Link
                    href={show(site.id)}
                    className="text-sm text-muted-foreground underline"
                >
                    {site.name}
                </Link>
                <h1 className="font-serif text-4xl tracking-tight">
                    Publishing
                </h1>
            </header>

            <section className="space-y-3 rounded-xl border bg-card p-5">
                <h2 className="text-lg font-semibold">
                    {live ? 'Published' : 'Unpublished'}
                </h2>
                {live && publicUrl && (
                    <a
                        href={publicUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="block w-fit text-sm wrap-anywhere underline"
                    >
                        Open public website
                    </a>
                )}
                {live && (
                    <Form
                        {...destroy.form(site.id)}
                        errorBag="unpublish"
                        onBefore={() =>
                            window.confirm('Take this website offline?')
                        }
                    >
                        {({ errors, processing }) => (
                            <div className="space-y-2">
                                <input
                                    type="hidden"
                                    name="version"
                                    value={site.publication_version}
                                />
                                <InputError message={errors.version} />
                                <Button disabled={processing} variant="outline">
                                    Unpublish
                                </Button>
                            </div>
                        )}
                    </Form>
                )}
                {!domain && (
                    <p className="text-sm text-muted-foreground">
                        A hosting domain must be configured to publish.
                    </p>
                )}
            </section>

            {domain && defaultHome && (
                <section className="space-y-4">
                    <h2 className="text-xl font-semibold">
                        Review saved pages
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Publishing takes a snapshot of these saved pages and the
                        current site theme. Visitors see that version until you
                        publish again.
                    </p>
                    <ul className="divide-y rounded-xl border">
                        {pages.map((page) => (
                            <li
                                key={page.id}
                                className="flex flex-wrap items-center justify-between gap-3 p-4"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium wrap-anywhere">
                                        {page.title}
                                    </p>
                                    <p className="text-sm wrap-anywhere text-muted-foreground">
                                        /{page.slug} · Draft version{' '}
                                        {page.draft_version}
                                    </p>
                                    {(page.seo_title ||
                                        page.seo_description) && (
                                        <div className="mt-2 text-sm wrap-anywhere">
                                            <p>
                                                {page.seo_title ??
                                                    `${page.title} · ${site.name}`}
                                            </p>
                                            {page.seo_description && (
                                                <p className="text-muted-foreground">
                                                    {page.seo_description}
                                                </p>
                                            )}
                                        </div>
                                    )}
                                </div>
                                <Button asChild variant="outline" size="sm">
                                    <a
                                        href={preview.url({
                                            site: site.id,
                                            page: page.id,
                                        })}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        aria-label={`Preview ${page.title}`}
                                    >
                                        Preview
                                    </a>
                                </Button>
                            </li>
                        ))}
                    </ul>
                    <Form
                        {...store.form(site.id)}
                        errorBag="publish"
                        onBefore={() =>
                            window.confirm('Make these saved pages public?')
                        }
                        className="space-y-4 rounded-xl border bg-card p-5"
                    >
                        {({ errors, processing }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="source"
                                    value={source}
                                />
                                <input
                                    type="hidden"
                                    name="version"
                                    value={site.publication_version}
                                />
                                {site.public_subdomain ? (
                                    <p className="text-sm wrap-anywhere">
                                        {site.public_subdomain}.{domain}
                                    </p>
                                ) : (
                                    <div className="grid max-w-lg gap-2">
                                        <Label htmlFor="subdomain">
                                            Subdomain
                                        </Label>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Input
                                                id="subdomain"
                                                name="subdomain"
                                                required
                                                maxLength={63}
                                                pattern={
                                                    '[a-z0-9](?:[a-z0-9\\-]{0,61}[a-z0-9])?'
                                                }
                                                className="max-w-48"
                                            />
                                            <span className="text-sm wrap-anywhere text-muted-foreground">
                                                .{domain}
                                            </span>
                                        </div>
                                    </div>
                                )}
                                <InputError message={errors.subdomain} />
                                <div className="grid max-w-sm gap-2">
                                    <Label htmlFor="homepage">Homepage</Label>
                                    <select
                                        key={defaultHome.id}
                                        id="homepage"
                                        name="homepage"
                                        defaultValue={defaultHome.id}
                                        className="rounded-md border bg-background p-2 text-sm"
                                    >
                                        {pages.map((page) => (
                                            <option
                                                key={page.id}
                                                value={page.id}
                                            >
                                                {page.title} (/{page.slug})
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.homepage} />
                                </div>
                                <InputError
                                    message={
                                        errors.source ??
                                        errors.version ??
                                        errors.publication
                                    }
                                />
                                <Button disabled={processing}>
                                    {live
                                        ? 'Publish update'
                                        : 'Publish website'}
                                </Button>
                            </>
                        )}
                    </Form>
                </section>
            )}
            {domain && !defaultHome && (
                <p className="text-sm text-muted-foreground">
                    Add a page to this website before publishing.
                </p>
            )}

            {publications.data.length > 0 && (
                <section className="space-y-3">
                    <h2 className="text-xl font-semibold">
                        Publication history
                    </h2>
                    <ul className="divide-y rounded-xl border">
                        {publications.data.map((publication) => (
                            <li
                                key={publication.id}
                                className="flex flex-wrap items-center justify-between gap-3 p-4"
                            >
                                <div>
                                    <p className="font-medium">
                                        Publication {publication.id}
                                        {publication.id ===
                                            site.live_publication_id &&
                                            ' · Live'}
                                    </p>
                                    <time
                                        dateTime={publication.created_at}
                                        className="text-sm text-muted-foreground"
                                    >
                                        {new Date(
                                            publication.created_at,
                                        ).toLocaleString()}
                                    </time>
                                </div>
                                {domain &&
                                    publication.id !==
                                        site.live_publication_id && (
                                        <Form
                                            {...restore.form({
                                                site: site.id,
                                                publication: publication.id,
                                            })}
                                            errorBag={`publication-${publication.id}`}
                                            onBefore={() =>
                                                window.confirm(
                                                    'Make this earlier publication live?',
                                                )
                                            }
                                        >
                                            {({ errors, processing }) => (
                                                <div className="space-y-2">
                                                    <input
                                                        type="hidden"
                                                        name="version"
                                                        value={
                                                            site.publication_version
                                                        }
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.version ??
                                                            errors.publication
                                                        }
                                                    />
                                                    <Button
                                                        variant="outline"
                                                        disabled={processing}
                                                    >
                                                        Restore publication
                                                    </Button>
                                                </div>
                                            )}
                                        </Form>
                                    )}
                            </li>
                        ))}
                    </ul>
                    <Pagination {...publications} />
                </section>
            )}
        </main>
    );
}
