import { ArrowUpRight, Globe2, History } from 'lucide-react';
import { Form, Head } from '@inertiajs/react';
import { Pagination } from '@/builder/pagination';
import { ReadinessList } from '@/builder/readiness';
import type { Issue } from '@/builder/readiness';
import type { Paginated, SavedPage, SiteSummary } from '@/builder/types';
import { CustomDomainSection } from '@/components/custom-domain';
import type { CustomDomain } from '@/components/custom-domain';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { siteToolLayout } from '@/layouts/app/site-tool-layout';
import { edit, preview } from '@/routes/pages';
import { destroy, restore, settings, store } from '@/routes/publications';

import { WorkspaceHeader, WorkspacePage } from '@/components/workspace-page';

type Props = {
    site: SiteSummary & {
        public_subdomain: string | null;
        live_publication_id: number | null;
        publication_version: number;
        suspended_at: string | null;
    };
    pages: (SavedPage & {
        seo_title: string | null;
        seo_description: string | null;
    })[];
    checks: Record<number, Issue[]>;
    domain: string | null;
    publicUrl: string | null;
    source: string;
    settingsSource: string;
    homepageId: number | null;
    publications: Paginated<{ id: number; created_at: string }>;
    customDomain: CustomDomain | null;
};

export default function Publishing({
    site,
    pages,
    checks,
    domain,
    publicUrl,
    source,
    settingsSource,
    homepageId,
    publications,
    customDomain,
}: Props) {
    const live = site.live_publication_id !== null;
    const suspended = site.suspended_at !== null;
    let status = live ? 'Published' : 'Unpublished';
    if (suspended) {
        status = 'Suspended';
    }
    const siteCacheTag = `site:${site.id}`;
    const defaultHome =
        pages.find((page) => page.id === homepageId) ??
        pages.find((page) => page.slug === 'home') ??
        pages[0];

    return (
        <WorkspacePage>
            <Head title={`Publishing · ${site.name}`} />
            <WorkspaceHeader title="Publishing" />

            <section className="space-y-3 rounded-xl border bg-card p-5">
                <div className="flex items-center gap-3">
                    <span
                        className="workspace-icon grid size-10 shrink-0 place-items-center rounded-lg"
                        aria-hidden="true"
                    >
                        <Globe2 size={19} />
                    </span>
                    <h2 className="font-serif text-2xl tracking-tight">
                        {status}
                    </h2>
                </div>
                {live && !suspended && publicUrl && (
                    <a
                        href={publicUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="inline-flex w-fit items-center gap-1.5 text-sm wrap-anywhere text-primary underline underline-offset-4"
                    >
                        Open public website{' '}
                        <ArrowUpRight size={14} aria-hidden="true" />
                    </a>
                )}
                {live && (
                    <Form
                        {...destroy.form(site.id)}
                        invalidateCacheTags={siteCacheTag}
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

            {customDomain && (
                <CustomDomainSection
                    siteId={site.id}
                    customDomain={customDomain}
                    liveUrl={live && !suspended ? publicUrl : null}
                />
            )}

            {live && domain && (
                <section className="space-y-3 rounded-xl border bg-card p-5">
                    <h2 className="font-serif text-2xl tracking-tight">
                        Site settings
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Apply the saved website name, theme, header, footer, and
                        custom CSS to the live pages.
                    </p>
                    <Form
                        {...settings.form(site.id)}
                        invalidateCacheTags={siteCacheTag}
                        errorBag="settings"
                    >
                        {({ errors, processing }) => (
                            <div className="space-y-2">
                                <input
                                    type="hidden"
                                    name="source"
                                    value={settingsSource}
                                />
                                <input
                                    type="hidden"
                                    name="version"
                                    value={site.publication_version}
                                />
                                <InputError
                                    message={
                                        errors.source ??
                                        errors.version ??
                                        errors.publication
                                    }
                                />
                                <Button variant="outline" disabled={processing}>
                                    Publish site settings
                                </Button>
                            </div>
                        )}
                    </Form>
                </section>
            )}

            {domain && defaultHome && (
                <section className="space-y-4">
                    <h2 className="font-serif text-2xl tracking-tight">
                        Review saved pages
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Publishing takes a snapshot of these saved pages and the
                        current site theme. Visitors see that version until you
                        publish again.
                    </p>
                    <ul className="divide-y rounded-xl border bg-card">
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
                                {(checks[page.id]?.length ?? 0) > 0 && (
                                    <div className="w-full">
                                        <ReadinessList
                                            issues={checks[page.id]}
                                            editUrl={edit.url({
                                                site: site.id,
                                                page: page.id,
                                            })}
                                        />
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                    <Form
                        {...store.form(site.id)}
                        invalidateCacheTags={siteCacheTag}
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
                                        ? 'Publish all saved pages'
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
                    <h2 className="flex items-center gap-2 font-serif text-2xl tracking-tight">
                        <History
                            size={19}
                            className="text-primary"
                            aria-hidden="true"
                        />{' '}
                        Publication history
                    </h2>
                    <ul className="divide-y rounded-xl border bg-card">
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
                                            invalidateCacheTags={siteCacheTag}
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
        </WorkspacePage>
    );
}

Publishing.layout = siteToolLayout;
