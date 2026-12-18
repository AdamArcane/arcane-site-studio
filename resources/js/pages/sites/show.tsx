import { Form, Head, Link, router } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    ChevronDown,
    Eye,
    FileText,
    House,
    Rocket,
    Trash2,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { Pagination } from '@/builder/pagination';
import { PublishPageDialog } from '@/builder/publish-page-dialog';
import { MenuFields } from '@/builder/menu-fields';
import type { Menus } from '@/builder/menu-fields';
import { fetchPageIssues } from '@/builder/readiness';
import type { Issue } from '@/builder/readiness';
import type {
    PagePublication,
    PublishSetup,
} from '@/builder/publish-page-dialog';
import { SitePublishPanel } from '@/builder/site-publish';
import type { SitePublish } from '@/builder/site-publish';
import type { Paginated, SavedPage, SiteSummary } from '@/builder/types';
import { AddPageDialog } from '@/components/add-page-dialog';
import type { PageGenerationOptions } from '@/components/add-page-dialog';
import { confirmVisit } from '@/components/confirm-visit';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { show as setup } from '@/routes/site-setup';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { WorkspacePage } from '@/components/workspace-page';
import { dashboard } from '@/routes';
import { show } from '@/routes/sites';
import * as pages from '@/routes/pages';
import './show.css';

type Props = {
    site: SiteSummary;
    menus: Menus;
    archived: boolean;
    canSetUp: boolean;
    publishStatus: SitePublish | null;
    generation: PageGenerationOptions;
    pageTemplates: { id: string; label: string; description: string }[];
    pages: Paginated<
        SavedPage & {
            seo_title: string | null;
            seo_description: string | null;
            show_in_header: boolean;
            show_in_footer: boolean;
            live: boolean;
            liveHomepage: boolean;
        }
    >;
    publication: Pick<
        PagePublication,
        | 'domain'
        | 'subdomain'
        | 'requiresSetup'
        | 'version'
        | 'pages'
        | 'homepageId'
    > & { preferredHomepageId: number | null };
};

function IconAction({
    label,
    destructive = false,
    onClick,
    children,
}: {
    label: string;
    destructive?: boolean;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    className={`size-11 ${destructive ? 'text-destructive hover:text-destructive' : ''}`}
                    aria-label={label}
                    onClick={onClick}
                >
                    {children}
                </Button>
            </TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}

export default function Site({
    site,
    menus,
    archived,
    canSetUp,
    publishStatus,
    generation,
    pageTemplates,
    pages: pageList,
    publication,
}: Props) {
    const [publishTarget, setPublishTarget] = useState<SavedPage>();
    const [publishOpen, setPublishOpen] = useState(false);
    const [savingHomepage, setSavingHomepage] = useState(false);
    const [publishing, setPublishing] = useState(false);
    const [publishError, setPublishError] = useState<string>();
    const publishTrigger = useRef<HTMLButtonElement>(null);
    const [checked, setChecked] = useState<{ id: number; issues: Issue[] }>();

    const makeHomepage =
        !publication.requiresSetup &&
        publishTarget?.id === publication.preferredHomepageId &&
        !pageList.data.find((page) => page.id === publishTarget?.id)
            ?.liveHomepage;

    async function checkPage(page: SavedPage) {
        setChecked(undefined);
        const issues = await fetchPageIssues(
            pages.checks.url({ site: site.id, page: page.id }),
        );
        setChecked({ id: page.id, issues });
    }

    function setHomepage(page: SavedPage) {
        router.put(
            pages.homepage.url({ site: site.id, page: page.id }),
            {},
            {
                preserveScroll: true,
                invalidateCacheTags: `site:${site.id}`,
                onStart: () => setSavingHomepage(true),
                onError: (errors) => toast.error(Object.values(errors)[0]),
                onFinish: () => setSavingHomepage(false),
            },
        );
    }

    function publishPage(setup?: PublishSetup) {
        if (!publishTarget) {
            return;
        }

        router.post(
            pages.publish.url({ site: site.id, page: publishTarget.id }),
            {
                version: publication.version,
                draft_version: publishTarget.draft_version,
                make_homepage: makeHomepage,
                ...setup,
            },
            {
                errorBag: 'publish-page',
                preserveScroll: true,
                invalidateCacheTags: `site:${site.id}`,
                onStart: () => {
                    setPublishing(true);
                    setPublishError(undefined);
                },
                onError: (errors) => setPublishError(Object.values(errors)[0]),
                onSuccess: () => setPublishOpen(false),
                onFinish: () => setPublishing(false),
            },
        );
    }

    return (
        <WorkspacePage>
            <Head title={`Pages · ${site.name}`} />
            <header className="flex flex-wrap items-end justify-between gap-4 border-b pb-5">
                <div className="min-w-0 space-y-1">
                    <p className="text-sm font-medium wrap-anywhere text-muted-foreground">
                        {site.name}
                    </p>
                    <h1 className="font-serif text-4xl tracking-tight sm:text-5xl">
                        Pages
                    </h1>
                </div>
                {!archived && (
                    <AddPageDialog
                        key={site.id}
                        siteId={site.id}
                        generation={generation}
                        templates={pageTemplates}
                    />
                )}
            </header>
            {publication.domain === null && (
                <p className="text-sm text-muted-foreground">
                    A hosting domain must be configured to publish.
                </p>
            )}
            {publishStatus && (
                <SitePublishPanel
                    siteId={site.id}
                    publication={publication}
                    status={publishStatus}
                />
            )}
            {canSetUp && (
                <section className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-primary/30 bg-primary/5 p-5">
                    <div className="min-w-0">
                        <h2 className="font-medium">
                            Build your website in a few minutes
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Answer a few questions and choose a look. You can
                            change everything afterwards.
                        </p>
                    </div>
                    <Button asChild>
                        <Link href={setup(site.id)}>Start guided setup</Link>
                    </Button>
                </section>
            )}
            <nav
                aria-label="Page filters"
                className="inline-flex w-fit gap-1 rounded-lg border bg-card p-1"
            >
                <Button asChild variant={archived ? 'ghost' : 'default'}>
                    <Link
                        href={show(site.id)}
                        aria-current={archived ? undefined : 'page'}
                    >
                        <FileText aria-hidden="true" />
                        Current
                    </Link>
                </Button>
                <Button asChild variant={archived ? 'default' : 'ghost'}>
                    <Link
                        href={show(site.id, { query: { archived: 1 } })}
                        aria-current={archived ? 'page' : undefined}
                    >
                        <Archive aria-hidden="true" />
                        Archived
                    </Link>
                </Button>
            </nav>
            <section className="space-y-4" aria-label="Website pages">
                {pageList.data.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        {archived
                            ? 'No archived pages.'
                            : 'This website has no pages yet.'}
                    </p>
                )}
                <ul className="space-y-3">
                    {pageList.data.map((page) => {
                        const params = { site: site.id, page: page.id };

                        return (
                            <li
                                key={page.id}
                                className="overflow-hidden rounded-xl border bg-card"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-4 p-4 sm:p-5">
                                    <div className="flex min-w-0 items-center gap-3">
                                        <span
                                            className="workspace-icon grid size-10 shrink-0 place-items-center rounded-lg"
                                            aria-hidden="true"
                                        >
                                            <FileText size={19} />
                                        </span>
                                        <div className="min-w-0">
                                            <div>
                                                <h2 className="inline font-serif text-xl leading-tight tracking-tight wrap-anywhere">
                                                    {archived ? (
                                                        page.title
                                                    ) : (
                                                        <Link
                                                            href={pages.edit(
                                                                params,
                                                            )}
                                                            title="Edit page"
                                                            className="rounded-sm underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                        >
                                                            {page.title}
                                                        </Link>
                                                    )}
                                                </h2>
                                                {!archived && (
                                                    <a
                                                        href={pages.preview.url(
                                                            params,
                                                        )}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        aria-label={`Preview draft of ${page.title}`}
                                                        title="Preview draft"
                                                        className="-my-2 ml-1 inline-grid size-9 place-items-center rounded-md align-middle text-muted-foreground hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring"
                                                    >
                                                        <Eye
                                                            aria-hidden="true"
                                                            className="size-[18px]"
                                                        />
                                                    </a>
                                                )}
                                            </div>
                                            <p className="text-sm wrap-anywhere text-muted-foreground">
                                                /{page.slug}
                                                {page.liveHomepage
                                                    ? ' · Live homepage'
                                                    : page.id ===
                                                        publication.homepageId
                                                      ? publication.requiresSetup
                                                          ? ' · Homepage'
                                                          : ' · Selected homepage'
                                                      : ''}
                                            </p>
                                        </div>
                                    </div>
                                    <div
                                        className="flex flex-wrap gap-2"
                                        role="group"
                                        aria-label={`${page.title} actions`}
                                    >
                                        {!archived && (
                                            <>
                                                <Tooltip>
                                                    <TooltipTrigger asChild>
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="icon"
                                                            className="size-11"
                                                            aria-label="Publish page"
                                                            aria-haspopup={
                                                                publication.domain
                                                                    ? 'dialog'
                                                                    : undefined
                                                            }
                                                            onClick={(
                                                                event,
                                                            ) => {
                                                                if (
                                                                    !publication.domain
                                                                ) {
                                                                    toast.error(
                                                                        'A hosting domain must be configured to publish.',
                                                                    );
                                                                    return;
                                                                }

                                                                publishTrigger.current =
                                                                    event.currentTarget;
                                                                setPublishTarget(
                                                                    page,
                                                                );
                                                                void checkPage(
                                                                    page,
                                                                );
                                                                setPublishError(
                                                                    undefined,
                                                                );
                                                                setPublishOpen(
                                                                    true,
                                                                );
                                                            }}
                                                        >
                                                            <Rocket
                                                                aria-hidden="true"
                                                                className="size-[18px]"
                                                            />
                                                        </Button>
                                                    </TooltipTrigger>
                                                    <TooltipContent>
                                                        Publish page
                                                    </TooltipContent>
                                                </Tooltip>
                                                {page.id ===
                                                publication.homepageId ? (
                                                    <Tooltip>
                                                        <TooltipTrigger asChild>
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="icon"
                                                                className="size-11 text-primary hover:text-primary"
                                                                aria-label="Selected homepage"
                                                                aria-disabled="true"
                                                            >
                                                                <House
                                                                    aria-hidden="true"
                                                                    className="size-[18px] fill-current"
                                                                />
                                                            </Button>
                                                        </TooltipTrigger>
                                                        <TooltipContent>
                                                            Selected homepage
                                                        </TooltipContent>
                                                    </Tooltip>
                                                ) : (
                                                    <Tooltip>
                                                        <TooltipTrigger asChild>
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="icon"
                                                                className="size-11"
                                                                aria-label="Set as homepage"
                                                                disabled={
                                                                    savingHomepage
                                                                }
                                                                onClick={() =>
                                                                    setHomepage(
                                                                        page,
                                                                    )
                                                                }
                                                            >
                                                                <House
                                                                    aria-hidden="true"
                                                                    className="size-[18px]"
                                                                />
                                                            </Button>
                                                        </TooltipTrigger>
                                                        <TooltipContent>
                                                            Set as homepage
                                                        </TooltipContent>
                                                    </Tooltip>
                                                )}
                                                <IconAction
                                                    label="Archive page"
                                                    onClick={() =>
                                                        confirmVisit(
                                                            page.live
                                                                ? `Archive “${page.title}”? It will be removed from your live website right away. You can restore the page later.`
                                                                : `Archive “${page.title}”? You can restore it later.`,
                                                            pages.archive(
                                                                params,
                                                            ),
                                                            {
                                                                data: {
                                                                    archived: true,
                                                                },
                                                                tag: `site:${site.id}`,
                                                            },
                                                        )
                                                    }
                                                >
                                                    <Archive
                                                        aria-hidden="true"
                                                        className="size-[18px]"
                                                    />
                                                </IconAction>
                                            </>
                                        )}
                                        {archived && (
                                            <IconAction
                                                label="Restore page"
                                                onClick={() =>
                                                    confirmVisit(
                                                        `Restore “${page.title}”? It will not be published until you publish it.`,
                                                        pages.archive(params),
                                                        {
                                                            data: {
                                                                archived: false,
                                                            },
                                                            tag: `site:${site.id}`,
                                                        },
                                                    )
                                                }
                                            >
                                                <ArchiveRestore
                                                    aria-hidden="true"
                                                    className="size-[18px]"
                                                />
                                            </IconAction>
                                        )}
                                        <IconAction
                                            label="Delete page"
                                            destructive
                                            onClick={() =>
                                                confirmVisit(
                                                    page.live
                                                        ? `Delete “${page.title}”? It will be removed from your live website right away, and its draft will be permanently deleted.`
                                                        : `Permanently delete “${page.title}” and its draft?`,
                                                    pages.destroy(params),
                                                    { tag: `site:${site.id}` },
                                                )
                                            }
                                        >
                                            <Trash2
                                                aria-hidden="true"
                                                className="size-[18px]"
                                            />
                                        </IconAction>
                                    </div>
                                </div>
                                {!archived && (
                                    <details className="website-page-settings border-t px-4 py-2 text-sm sm:px-5">
                                        <summary className="flex w-fit cursor-pointer items-center gap-2 rounded-sm py-1 font-medium text-muted-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">
                                            <ChevronDown
                                                size={15}
                                                aria-hidden="true"
                                            />
                                            Page settings
                                        </summary>
                                        <Form
                                            {...pages.update.form(params)}
                                            errorBag={`page-${page.id}`}
                                            className="my-4 grid max-w-sm gap-2"
                                        >
                                            {({ errors, processing }) => (
                                                <>
                                                    <Label
                                                        htmlFor={`title-${page.id}`}
                                                    >
                                                        Title
                                                    </Label>
                                                    <Input
                                                        id={`title-${page.id}`}
                                                        name="title"
                                                        defaultValue={
                                                            page.title
                                                        }
                                                        required
                                                        maxLength={120}
                                                    />
                                                    <InputError
                                                        message={errors.title}
                                                    />
                                                    <Label
                                                        htmlFor={`slug-${page.id}`}
                                                    >
                                                        Page URL path
                                                    </Label>
                                                    <Input
                                                        id={`slug-${page.id}`}
                                                        name="slug"
                                                        defaultValue={page.slug}
                                                        pattern="[a-z0-9]+(-[a-z0-9]+)*"
                                                        required
                                                        maxLength={120}
                                                    />
                                                    <InputError
                                                        message={errors.slug}
                                                    />
                                                    <Label
                                                        htmlFor={`seo-title-${page.id}`}
                                                    >
                                                        Search title
                                                    </Label>
                                                    <Input
                                                        id={`seo-title-${page.id}`}
                                                        name="seo_title"
                                                        defaultValue={
                                                            page.seo_title ?? ''
                                                        }
                                                        placeholder={`${page.title} · ${site.name}`}
                                                        maxLength={120}
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.seo_title
                                                        }
                                                    />
                                                    <Label
                                                        htmlFor={`seo-description-${page.id}`}
                                                    >
                                                        Search description
                                                    </Label>
                                                    <textarea
                                                        id={`seo-description-${page.id}`}
                                                        name="seo_description"
                                                        defaultValue={
                                                            page.seo_description ??
                                                            ''
                                                        }
                                                        maxLength={320}
                                                        rows={3}
                                                        className="rounded-md border bg-background p-2"
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.seo_description
                                                        }
                                                    />
                                                    <MenuFields
                                                        siteId={site.id}
                                                        menus={menus}
                                                        header={
                                                            page.show_in_header
                                                        }
                                                        footer={
                                                            page.show_in_footer
                                                        }
                                                    />
                                                    <Button
                                                        className="w-fit"
                                                        variant="outline"
                                                        disabled={processing}
                                                    >
                                                        Save page settings
                                                    </Button>
                                                </>
                                            )}
                                        </Form>
                                    </details>
                                )}
                            </li>
                        );
                    })}
                </ul>
                <Pagination {...pageList} />
            </section>
            {publishTarget && (
                <PublishPageDialog
                    key={`${publishTarget.id}:${publication.homepageId}`}
                    publication={{ ...publication, pageId: publishTarget.id }}
                    pageTitle={publishTarget.title}
                    makeHomepage={makeHomepage}
                    open={publishOpen}
                    busy={publishing}
                    error={publishError}
                    issues={
                        checked?.id === publishTarget.id
                            ? checked.issues
                            : undefined
                    }
                    editUrl={pages.edit.url({
                        site: site.id,
                        page: publishTarget.id,
                    })}
                    onOpenChange={(open) => {
                        if (!publishing) setPublishOpen(open);
                    }}
                    onCloseAutoFocus={() => publishTrigger.current?.focus()}
                    onSubmit={publishPage}
                />
            )}
        </WorkspacePage>
    );
}

Site.layout = ({ site }: Props) => ({
    site,
    headerBack: {
        href: dashboard(),
        label: 'Your websites',
    },
});
