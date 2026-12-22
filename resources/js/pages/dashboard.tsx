import { Form, Head, Link, router } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    ArrowUpRight,
    EllipsisVertical,
    PanelsTopLeft,
    Plus,
    Trash2,
} from 'lucide-react';
import { Pagination } from '@/builder/pagination';
import type { Paginated, SiteSummary } from '@/builder/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Label } from '@/components/ui/label';
import { WorkspacePage } from '@/components/workspace-page';
import { dashboard } from '@/routes';
import { edit as billing } from '@/routes/billing';
import { archive, destroy, show, store } from '@/routes/sites';
import './dashboard.css';

type DashboardSite = SiteSummary & {
    pages_count: number;
    suspended_at: string | null;
    archived: boolean;
    subscribed: boolean;
};

type Props = {
    sites: Paginated<DashboardSite>;
    upgradeToAdd: { name: string; count: number } | null;
    archived: boolean;
    archivedCount: number;
    accountPlan: {
        name: 'free' | 'plus';
        limit: number;
        used: number;
        deadline: string | null;
    } | null;
};

function SiteActions({ site }: { site: DashboardSite }) {
    function setArchived(archived: boolean) {
        if (
            archived &&
            !window.confirm(
                site.subscribed
                    ? `Archive “${site.name}”? It goes offline, but its Plus subscription keeps billing until you cancel it. You can restore it any time.`
                    : `Archive “${site.name}”? It goes offline and stops counting toward your website limit. You can restore it any time.`,
            )
        ) {
            return;
        }

        router.put(
            archive.url(site.id),
            { archived },
            { preserveScroll: true },
        );
    }

    function remove() {
        if (
            window.confirm(
                site.subscribed
                    ? `Permanently delete “${site.name}” and all its pages? Its Plus subscription is cancelled immediately, without a refund for unused time.`
                    : `Permanently delete “${site.name}” and all its pages? This cannot be undone.`,
            )
        ) {
            router.delete(destroy.url(site.id), { preserveScroll: true });
        }
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="secondary"
                    size="icon"
                    className="absolute top-3 right-3 z-10 size-9 shadow-sm"
                    aria-label={`Actions for ${site.name}`}
                >
                    <EllipsisVertical aria-hidden="true" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {site.archived ? (
                    <DropdownMenuItem onSelect={() => setArchived(false)}>
                        <ArchiveRestore aria-hidden="true" /> Restore
                    </DropdownMenuItem>
                ) : (
                    <DropdownMenuItem onSelect={() => setArchived(true)}>
                        <Archive aria-hidden="true" /> Archive
                    </DropdownMenuItem>
                )}
                <DropdownMenuSeparator />
                <DropdownMenuItem variant="destructive" onSelect={remove}>
                    <Trash2 aria-hidden="true" /> Delete…
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function Filter({
    archived,
    archivedCount,
}: {
    archived: boolean;
    archivedCount: number;
}) {
    if (!archived && archivedCount === 0) {
        return null;
    }

    const tab = (active: boolean) =>
        `rounded-md px-3 py-1.5 text-sm font-medium focus-visible:outline-2 focus-visible:outline-ring ${
            active
                ? 'bg-primary text-primary-foreground'
                : 'text-muted-foreground hover:bg-muted'
        }`;

    return (
        <nav aria-label="Website list" className="flex gap-1">
            <Link
                href={dashboard()}
                className={tab(!archived)}
                aria-current={archived ? undefined : 'page'}
            >
                Active
            </Link>
            <Link
                href={dashboard({ query: { archived: 1 } })}
                className={tab(archived)}
                aria-current={archived ? 'page' : undefined}
            >
                Archived{archivedCount ? ` (${archivedCount})` : ''}
            </Link>
        </nav>
    );
}

function siteInitial(name: string) {
    // Preserve emoji and other composed characters from website names.
    const segments = new Intl.Segmenter(undefined, { granularity: 'grapheme' });
    return segments.segment(name).containing(0)?.segment.toLocaleUpperCase();
}

export default function Dashboard({
    sites,
    upgradeToAdd,
    accountPlan,
    archived,
    archivedCount,
}: Props) {
    const planName = accountPlan?.name === 'plus' ? 'Plus' : 'Free';
    const slotUsage = accountPlan
        ? `${planName} plan · ${accountPlan.used} of ${accountPlan.limit} active websites`
        : null;
    const billingLabel = accountPlan?.deadline
        ? 'Choose a website'
        : accountPlan?.name === 'plus'
          ? 'Manage plan'
          : 'See Plus';
    const accountLimitMessage = accountPlan?.deadline
        ? `You have more websites than your plan includes. Choose one to keep before ${new Date(accountPlan.deadline).toLocaleDateString()}.`
        : accountPlan?.name === 'plus'
          ? 'You have reached your website limit. Archive a website to make room for another.'
          : 'Upgrade your account to Plus for up to three active websites.';

    return (
        <WorkspacePage>
            <Head title="Your websites" />
            <header className="workspace-banner websites-banner">
                <h1 className="font-serif text-[clamp(2.6rem,5vw,4.5rem)] leading-none tracking-[-0.05em]">
                    Your websites
                </h1>
                {slotUsage && <p className="text-sm">{slotUsage}</p>}
                {upgradeToAdd ? (
                    <div className="grid min-w-0 justify-items-start gap-3">
                        {accountPlan ? (
                            <p className="text-sm wrap-anywhere">
                                {accountLimitMessage}
                            </p>
                        ) : (
                            <p className="text-sm wrap-anywhere">
                                {upgradeToAdd.count === 1
                                    ? `Your account includes one Free website. Upgrade ${upgradeToAdd.name} to Plus to add another.`
                                    : `Your account includes one Free website, and you have ${upgradeToAdd.count}. Upgrade them to Plus to add another.`}
                            </p>
                        )}
                        <Button asChild className="websites-create h-11">
                            <Link href={billing()}>{billingLabel}</Link>
                        </Button>
                    </div>
                ) : (
                    <Form {...store.form()} className="grid min-w-0 gap-2.5">
                        {({ errors, processing }) => (
                            <>
                                <Label htmlFor="site-name">Website name</Label>
                                <div className="flex flex-col gap-2 min-[480px]:flex-row">
                                    <Input
                                        id="site-name"
                                        name="name"
                                        placeholder="e.g. Studio North"
                                        maxLength={120}
                                        required
                                        aria-invalid={Boolean(errors.name)}
                                        aria-describedby={
                                            errors.name
                                                ? 'website-name-error'
                                                : undefined
                                        }
                                        className="websites-name-input h-11 min-w-0 text-base sm:text-sm"
                                    />
                                    <Button
                                        disabled={processing}
                                        className="websites-create h-11 shrink-0"
                                    >
                                        <Plus aria-hidden="true" />
                                        Create website
                                    </Button>
                                </div>
                                <InputError
                                    id="website-name-error"
                                    message={errors.name}
                                    className="websites-create-error"
                                />
                            </>
                        )}
                    </Form>
                )}
            </header>

            <Filter archived={archived} archivedCount={archivedCount} />
            {sites.data.length ? (
                <ul className="grid gap-4 sm:grid-cols-2 lg:gap-5 xl:grid-cols-3">
                    {sites.data.map((site) => (
                        <li key={site.id} className="relative min-w-0">
                            <SiteActions site={site} />
                            <Link
                                href={site.archived ? '#' : show(site.id)}
                                {...(site.archived
                                    ? {
                                          'aria-disabled': true,
                                          tabIndex: -1,
                                          onClick: (event) =>
                                              event.preventDefault(),
                                      }
                                    : {})}
                                className={`websites-card group block h-full overflow-hidden rounded-xl border bg-card focus-visible:outline-2 focus-visible:outline-offset-3 focus-visible:outline-ring ${
                                    site.archived ? 'opacity-70 grayscale' : ''
                                }`}
                            >
                                <div
                                    className="websites-cover"
                                    aria-hidden="true"
                                >
                                    <div className="websites-browser">
                                        <div className="websites-browser-bar">
                                            <span />
                                            <span />
                                            <span />
                                        </div>
                                        <div className="websites-browser-hero">
                                            <span className="websites-monogram">
                                                {siteInitial(site.name)}
                                            </span>
                                            <span className="websites-browser-lines">
                                                <span />
                                                <span />
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div className="flex items-center justify-between gap-3 p-5">
                                    <div className="min-w-0">
                                        <h2 className="font-serif text-2xl leading-tight tracking-tight wrap-anywhere">
                                            {site.name}
                                        </h2>
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            {site.pages_count}{' '}
                                            {site.pages_count === 1
                                                ? 'page'
                                                : 'pages'}
                                            {site.archived && (
                                                <span className="font-medium">
                                                    {' · Archived'}
                                                </span>
                                            )}
                                            {site.suspended_at && (
                                                <span className="font-medium text-destructive">
                                                    {' · Suspended'}
                                                </span>
                                            )}
                                        </p>
                                    </div>
                                    <span
                                        className="workspace-icon grid size-9 shrink-0 place-items-center rounded-full"
                                        aria-hidden="true"
                                    >
                                        <ArrowUpRight size={17} />
                                    </span>
                                </div>
                            </Link>
                        </li>
                    ))}
                </ul>
            ) : (
                <section className="websites-empty grid justify-items-center gap-3 rounded-xl border border-dashed p-8 text-center sm:p-12">
                    <span
                        className="workspace-icon grid size-11 place-items-center rounded-lg"
                        aria-hidden="true"
                    >
                        <PanelsTopLeft size={21} />
                    </span>
                    <h2 className="font-serif text-2xl tracking-tight">
                        {archived
                            ? 'No archived websites'
                            : 'Start with your first website'}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {archived
                            ? 'Archived websites are offline and appear here until you restore or delete them.'
                            : 'Create a website above to start editing its homepage.'}
                    </p>
                </section>
            )}
            <Pagination {...sites} />
        </WorkspacePage>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Your websites', href: dashboard() }],
};
