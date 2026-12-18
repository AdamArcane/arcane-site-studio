import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { SiteMediaProvider, useSiteImage } from '@/builder/site-media';
import type { SiteDesign } from '@/builder/theme';
import type { SiteSummary } from '@/builder/types';
import { AssetPicker } from '@/components/asset-picker';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';
import { siteToolLayout } from '@/layouts/app/site-tool-layout';
import { update } from '@/routes/site-seo';

type Seo = {
    faviconId: string | null;
    description: string | null;
    shareImageId: string | null;
    hideFromSearch: boolean;
};

type Props = {
    site: SiteSummary;
    seo: Seo;
    design: SiteDesign;
    address: string | null;
};

const MAX_DESCRIPTION = 300;
// Search results usually cut descriptions at about this length.
const SEARCH_LENGTH = 160;

export default function SearchAndSharing(props: Props) {
    return (
        <SiteMediaProvider key={props.design.siteId} design={props.design}>
            <SeoForm {...props} />
        </SiteMediaProvider>
    );
}

function SeoForm({ site, seo, address }: Props) {
    const form = useForm<Seo>(seo);
    const favicon = useSiteImage(form.data.faviconId);
    const share = useSiteImage(form.data.shareImageId);
    const description = form.data.description ?? '';
    const host = address ? new URL(address).host : 'your-website.example';

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.put(update.url(site.id), { preserveScroll: true });
    }

    return (
        <WorkspacePage>
            <Head title={`Search and sharing · ${site.name}`} />
            <WorkspaceHeader title="Search and sharing">
                <p className="text-sm">
                    How your website looks in browser tabs, search results, and
                    link previews. Publish a new version to make changes live.
                </p>
            </WorkspaceHeader>
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,26rem)]">
                <form onSubmit={save} className="min-w-0 space-y-5">
                    <section className="space-y-5 rounded-xl border bg-card p-5 sm:p-7">
                        <h2 className="font-serif text-2xl tracking-tight">
                            Favicon
                        </h2>
                        <div className="grid gap-2">
                            <Label htmlFor="site-favicon">
                                Browser tab icon
                            </Label>
                            <p
                                id="site-favicon-hint"
                                className="text-sm text-muted-foreground"
                            >
                                Use a square image at least 96 pixels wide.
                                Without one, visitors see the Arcane Sites icon.
                            </p>
                            <AssetPicker
                                id="site-favicon"
                                label="Favicon"
                                value={form.data.faviconId}
                                onChange={(id) => form.setData('faviconId', id)}
                            />
                            <InputError message={form.errors.faviconId} />
                        </div>
                    </section>
                    <section className="space-y-5 rounded-xl border bg-card p-5 sm:p-7">
                        <h2 className="font-serif text-2xl tracking-tight">
                            Search and sharing defaults
                        </h2>
                        <div className="grid gap-2">
                            <Label htmlFor="site-description">
                                Search description
                            </Label>
                            <p
                                id="site-description-hint"
                                className="text-sm text-muted-foreground"
                            >
                                Used on any page that has no description of its
                                own. Say what the website offers in a sentence
                                or two.
                            </p>
                            <textarea
                                id="site-description"
                                rows={4}
                                maxLength={MAX_DESCRIPTION}
                                value={description}
                                aria-describedby="site-description-hint site-description-count"
                                aria-invalid={Boolean(form.errors.description)}
                                className="w-full rounded-md border bg-background p-3 text-base focus-visible:outline-2 focus-visible:outline-ring"
                                onChange={(event) =>
                                    form.setData(
                                        'description',
                                        event.target.value || null,
                                    )
                                }
                            />
                            <p
                                id="site-description-count"
                                className="text-xs text-muted-foreground"
                            >
                                {description.length} of {MAX_DESCRIPTION}{' '}
                                characters. About {SEARCH_LENGTH} show in search
                                results.
                            </p>
                            <InputError message={form.errors.description} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="site-share-image">
                                Default share image
                            </Label>
                            <p
                                id="site-share-image-hint"
                                className="text-sm text-muted-foreground"
                            >
                                Shown when a link to any page is shared in
                                messages and on social networks. A wide image,
                                about 1200 × 630 pixels, works best.
                            </p>
                            <AssetPicker
                                id="site-share-image"
                                label="Share image"
                                value={form.data.shareImageId}
                                onChange={(id) =>
                                    form.setData('shareImageId', id)
                                }
                            />
                            <InputError message={form.errors.shareImageId} />
                        </div>
                    </section>
                    <section className="space-y-3 rounded-xl border bg-card p-5 sm:p-7">
                        <h2 className="font-serif text-2xl tracking-tight">
                            Search engines
                        </h2>
                        <Label className="flex items-start gap-3 font-normal">
                            <input
                                type="checkbox"
                                className="mt-1"
                                checked={form.data.hideFromSearch}
                                aria-describedby="site-hide-hint"
                                onChange={(event) =>
                                    form.setData(
                                        'hideFromSearch',
                                        event.target.checked,
                                    )
                                }
                            />
                            <span>
                                Hide this website from search engines
                                <span
                                    id="site-hide-hint"
                                    className="block text-sm text-muted-foreground"
                                >
                                    Asks Google and others not to list your
                                    pages. People with the link can still visit,
                                    and well-behaved search engines respect the
                                    request but it is not a password.
                                </span>
                            </span>
                        </Label>
                        <InputError message={form.errors.hideFromSearch} />
                    </section>
                    <Button disabled={form.processing}>
                        {form.processing
                            ? 'Saving…'
                            : 'Save search and sharing'}
                    </Button>
                </form>
                <section
                    aria-label="Previews"
                    className="min-w-0 space-y-5 xl:sticky xl:top-6"
                >
                    <div className="space-y-2 rounded-xl border bg-card p-5">
                        <h2 className="text-sm font-medium">Browser tab</h2>
                        <div className="flex w-full max-w-64 items-center gap-2 rounded-t-lg border bg-muted/60 px-3 py-2 text-xs">
                            {favicon ? (
                                <img
                                    src={favicon.url}
                                    alt=""
                                    className="size-4 shrink-0 object-contain"
                                />
                            ) : (
                                <img
                                    src="/favicon.svg"
                                    alt=""
                                    className="size-4 shrink-0 rounded-[3px]"
                                />
                            )}
                            <span className="truncate">{site.name}</span>
                        </div>
                    </div>
                    <div className="space-y-2 rounded-xl border bg-card p-5">
                        <h2 className="text-sm font-medium">Search result</h2>
                        <div className="min-w-0 space-y-0.5">
                            <p className="truncate text-xs text-muted-foreground">
                                {host}
                            </p>
                            <p className="truncate text-lg text-primary">
                                {site.name}
                            </p>
                            <p className="line-clamp-2 text-sm text-muted-foreground">
                                {description ||
                                    'Without a description, search engines choose text from the page.'}
                            </p>
                        </div>
                    </div>
                    <div className="space-y-2 rounded-xl border bg-card p-5">
                        <h2 className="text-sm font-medium">Link preview</h2>
                        <div className="overflow-hidden rounded-lg border bg-background">
                            {share ? (
                                <img
                                    src={share.url}
                                    alt=""
                                    className="aspect-[1200/630] w-full object-cover"
                                />
                            ) : (
                                <div className="grid aspect-[1200/630] w-full place-items-center bg-muted/60 text-xs text-muted-foreground">
                                    No share image
                                </div>
                            )}
                            <div className="space-y-0.5 border-t p-3">
                                <p className="truncate text-xs text-muted-foreground uppercase">
                                    {host}
                                </p>
                                <p className="truncate text-sm font-medium">
                                    {site.name}
                                </p>
                                <p className="line-clamp-2 text-xs text-muted-foreground">
                                    {description}
                                </p>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </WorkspacePage>
    );
}

SearchAndSharing.layout = siteToolLayout;
